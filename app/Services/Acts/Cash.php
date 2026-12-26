<?php

namespace App\Services\Acts;

use App\Exceptions\Refused;
use App\Models\Charge;
use App\Models\Conflict;
use App\Models\Enrolment;
use App\Models\Entry;
use App\Models\Group;
use App\Models\Member;
use App\Models\Move;
use App\Models\Pay;
use App\Models\Receipt;
use App\Models\Record;
use App\Models\Share;
use App\Models\Student;
use App\Services\Approvals;
use App\Services\Billing;
use App\Services\Book;
use App\Services\Desk;
use App\Services\Notify;
use App\Services\Shares;
use App\Support\Audits;
use App\Support\Counter;
use App\Support\In;
use App\Support\Money;
use App\Support\Platform;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Fees, receipts, donations, expenses and wages. */
class Cash
{
    // ------------------------------------------------------------------ bills

    /** The bills of a month, group by group, so a big institute goes in small portions. */
    public function run(array $d): array
    {
        $d = In::check($d, ['month' => 'required|date_format:Y-m', 'group' => 'required|uuid']);

        return Billing::month(Group::need($d['group']), $d['month']);
    }

    /** One more bill for one student or for a whole group: an exam, a dress, a trip. */
    public function charge(array $d): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'head' => 'required|string|max:40', 'label' => 'required|string|max:150', 'amount' => 'required|integer|between:1,100000000', 'due_on' => 'required|date_format:Y-m-d', 'group' => 'nullable|uuid', 'students' => 'nullable|array|max:2000', 'students.*' => 'uuid', 'sure' => 'nullable|boolean']);
        $on = $d['group'] ?? null ? Enrolment::where('group_id', Group::need($d['group'])->id)->whereIn('state', ['active', 'paused'])->get()
            : Student::whereIn('uuid', $d['students'] ?? [])->get()->map(fn (Student $s) => Enrolment::where('student_id', $s->id)->whereIn('state', ['active', 'paused', 'waiting'])->orderBy('id')->first() ?? Enrolment::where('student_id', $s->id)->latest('id')->first())->filter();
        // The rule about paying for admission again. The words and the text come from the admin, because the rule can change.
        $words = array_filter(array_map(trim(...), explode(',', (string) Platform::rule('readmission_words'))));
        if (! ($d['sure'] ?? false) && ! Tenant::institute()->hasFamily('coaching') && (Str::contains(mb_strtolower($d['label']), array_map(mb_strtolower(...), $words)) || $d['head'] === 'admission') && $on->contains(fn (Enrolment $e): bool => Enrolment::where('student_id', $e->student_id)->where('id', '<', $e->id)->where('state', 'done')->exists())) {
            throw new Refused('READMISSION', (string) Platform::rule('readmission_text'), 'The rules may not allow a fee for admission again. Check the newest one.', 422, ['ask' => true]);
        }
        $made = 0;
        foreach ($on as $e) {
            $made += Billing::charge($e, $d['head'], 'x-'.$d['uuid'], $d['label'], $d['amount'], $d['due_on']) ? 1 : 0;
        }

        return ['made' => $made];
    }

    /** Less to pay for one bill. Needs a reason and somebody who may allow it. */
    public function waive(array $d): array
    {
        $c = In::check($d, ['charge' => 'required|uuid', 'amount' => 'required|integer|between:1,100000000', 'reason' => 'required|string|max:300', 'kind' => 'nullable|in:waiver,discount,fix']);
        $charge = Charge::with('student')->where('uuid', $c['charge'])->firstOrFail();
        if ($c['amount'] > (int) Tenant::institute()->setting('discount_limit') && ($wait = Approvals::pass('fee.waive', "{$charge->student->name}: {$charge->label}, ছাড় ".Money::taka($c['amount']), $c, $c['reason']))) {
            return $wait;
        }
        Billing::change($charge, -$c['amount'], $c['kind'] ?? 'waiver', $c['reason'], Approvals::$by[0] ?? Tenant::member()?->id);
        Audits::note('fee.waive', $charge->uuid, ['amount' => $c['amount'], 'reason' => $c['reason']]);

        return ['due' => Book::due($charge)];
    }

    // ------------------------------------------------------------------ receipts

    /** The number of the next receipt of this device. Numbers have no gaps; a cancelled receipt stays and gets one of its own. */
    private static function number(?string $wanted): string
    {
        $prefix = Desk::$prefix ?? 'W';
        if ($wanted !== null && preg_match('/^([A-Z]{1,3})-(\d{1,9})$/', $wanted, $m) && $m[1] === $prefix && (int) $m[2] !== Counter::now("receipt:$prefix") + 1) {
            // The memory of the device was lost, or the number was used: the server goes on counting, and the device hears the right one.
            $wanted = null;
        }

        return $prefix.'-'.Counter::next("receipt:$prefix");
    }

    /** @param array<string, mixed> $row */
    private static function receipt(array $row, CarbonImmutable $at, ?string $no = null): Receipt
    {
        return Receipt::create($row + ['branch_id' => Tenant::branch()->id, 'no' => self::number($no), 'day' => $at->format('Y-m-d'), 'at' => $at, 'member_id' => Tenant::member()?->id, 'token' => Str::random(24)]);
    }

    /**
     * Money from a family: any number of bills of any of their children, part of a bill, or money ahead. The money was taken, so it is always
     * written down. What another phone took for the same month meanwhile stays as money ahead, and the accountant finds it under conflicts.
     */
    public function take(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'no' => 'nullable|string|max:24', 'account' => 'required|string|max:60', 'trx' => 'nullable|string|max:80', 'note' => 'nullable|string|max:200', 'claim' => 'nullable|uuid',
            'lines' => 'present|array|max:200', 'lines.*.charge' => 'required|uuid', 'lines.*.amount' => 'required|integer|between:1,1000000000', 'ahead' => 'nullable|array|max:20', 'ahead.*.student' => 'required|uuid', 'ahead.*.amount' => 'required|integer|between:1,1000000000']);
        $account = Book::account($d['account']);
        if ($account === 'cash' && Tenant::institute()->setting('bank_only') && ! Tenant::institute()->hasFamily('coaching')) {
            throw new Refused('BANK_ONLY', 'এই প্রতিষ্ঠানে ফি শুধু ব্যাংক বা অনলাইনে নেওয়া হয়।', 'Fees are only taken by bank or online here.');
        }
        $charges = Charge::with('student')->whereIn('uuid', array_column($d['lines'], 'charge'))->get()->keyBy('uuid');
        $total = array_sum(array_column($d['lines'], 'amount')) + array_sum(array_column($d['ahead'] ?? [], 'amount'));
        $total > 0 || throw new Refused('EMPTY', 'কোনো টাকা লেখা হয়নি।', 'No amount was entered.');
        $people = Student::whereIn('uuid', array_column($d['ahead'] ?? [], 'student'))->get()->keyBy('uuid');
        $first = $charges->first()?->student ?? $people->first() ?? throw new Refused('NOT_FOUND', 'শিক্ষার্থী পাওয়া যায়নি।', 'The student was not found.');
        $names = [];
        $r = self::receipt(['uuid' => $d['uuid'], 'kind' => 'fee', 'family_id' => $first->family_id, 'student_id' => $first->id, 'total' => $total, 'account' => $account, 'trx' => $d['trx'] ?? null], $at, $d['no'] ?? null);
        $heads = [];
        $over = [];
        foreach ($d['lines'] as $l) {
            $c = $charges[$l['charge']] ?? throw new Refused('NOT_FOUND', 'বিলটি পাওয়া যায়নি।', 'The bill was not found.');
            $names[] = ['student' => $c->student->uuid, 'label' => $c->label, 'amount' => $l['amount']];
            $n = max(0, min($l['amount'], Book::due($c)));
            if ($n > 0) {
                Shares::paid(Pay::create(['receipt_id' => $r->id, 'charge_id' => $c->id, 'student_id' => $c->student_id, 'amount' => $n]), $c);
                $key = $c->head.'|'.$c->group_id;
                $heads[$key] = ($heads[$key] ?? 0) + $n;
            }
            if ($l['amount'] > $n) {
                Pay::create(['receipt_id' => $r->id, 'student_id' => $c->student_id, 'amount' => $l['amount'] - $n]);
                $heads['advance|'] = ($heads['advance|'] ?? 0) + $l['amount'] - $n;
                $over[] = ['label' => $c->label, 'name' => $c->student->name, 'student' => $c->student->uuid, 'amount' => $l['amount'] - $n];
            }
        }
        foreach ($d['ahead'] ?? [] as $l) {
            $s = $people[$l['student']] ?? throw new Refused('NOT_FOUND', 'শিক্ষার্থী পাওয়া যায়নি।', 'The student was not found.');
            Pay::create(['receipt_id' => $r->id, 'student_id' => $s->id, 'amount' => $l['amount']]);
            $names[] = ['student' => $s->uuid, 'label' => 'অগ্রিম', 'amount' => $l['amount']];
            $heads['advance|'] = ($heads['advance|'] ?? 0) + $l['amount'];
        }
        foreach ($heads as $key => $n) {
            [$head, $group] = explode('|', $key);
            Book::write(['day' => $at->format('Y-m-d'), 'account' => Book::into($account, Tenant::member()), 'head' => $head, 'kind' => 'fee', 'amount' => $n, 'group_id' => $group ?: null, 'receipt_id' => $r->id, 'party' => $first->uuid, 'ref' => $d['trx'] ?? null, 'note' => $d['note'] ?? null]);
        }
        foreach ($over as $o) {
            Conflict::create(['branch_id' => Tenant::branch()->id, 'member_id' => Tenant::member()?->id, 'type' => 'receipt.take', 'data' => $o + ['receipt' => $r->uuid, 'no' => $r->no], 'reason' => 'PAID_TWICE', 'at' => $at,
                'bn' => "{$o['name']}: {$o['label']} আগেই নেওয়া হয়েছে। রসিদ {$r->no}-এর ".Money::taka($o['amount']).' অগ্রিম হিসেবে জমা আছে।', 'en' => "{$o['name']}: {$o['label']} was paid already. The money of receipt {$r->no} is kept as paid ahead."]);
        }
        if (! empty($d['claim'])) {
            $claim = Record::where('kind', 'claim')->where('uuid', $d['claim'])->firstOrFail();
            $claim->state === 'waiting' || throw new Refused('DECIDED', 'এই জমার রসিদ আগেই হয়েছে।', 'There is a receipt for this already.');
            $claim->update(['state' => 'yes', 'ref' => $r->uuid]);
        }
        foreach (Student::whereIn('uuid', array_unique(array_column($names, 'student')))->get() as $s) {
            $of = array_sum(array_column(array_filter($names, fn (array $n): bool => $n['student'] === $s->uuid), 'amount'));
            Notify::family($s, 'paid', 'ফি পাওয়া গেছে', ['amount' => Money::taka($of), 'no' => Money::digits($r->no)], '/fees', "paid:$r->uuid:$s->uuid");
        }

        return ['no' => $r->no, 'token' => $r->token, 'over' => $over];
    }

    /** A receipt is never deleted. A second one with the same amount below zero takes it back, with a reason. */
    public function cancel(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'receipt' => 'required|uuid', 'reason' => 'required|string|min:3|max:300']);
        $r = Receipt::need($d['receipt']);
        if ($r->cancels_id || Receipt::where('cancels_id', $r->id)->exists()) {
            throw new Refused('CANCELLED', 'রসিদটি আগেই বাতিল হয়েছে।', 'This receipt was cancelled already.');
        }
        if ($wait = Approvals::pass('receipt.cancel', "রসিদ {$r->no} বাতিল, ".Money::taka($r->total), $d, $d['reason'])) {
            return $wait;
        }
        // The money of a cancelled receipt may have been handed over meanwhile, so it goes back from where it is now.
        $x = self::receipt(['uuid' => $d['uuid'], 'kind' => $r->kind, 'family_id' => $r->family_id, 'student_id' => $r->student_id, 'donor' => $r->donor, 'total' => -$r->total, 'account' => $r->account, 'trx' => $r->trx, 'cancels_id' => $r->id, 'data' => ['reason' => $d['reason'], 'of' => $r->no]], $at);
        foreach (Pay::where('receipt_id', $r->id)->selectRaw('charge_id, student_id, sum(amount) as amount')->groupBy('charge_id', 'student_id')->get() as $p) {
            $back = Pay::create(['receipt_id' => $x->id, 'charge_id' => $p->charge_id, 'student_id' => $p->student_id, 'amount' => -$p->amount]);
            // The share goes back by the agreement it was made with.
            $p->charge_id && self::shareBack($r, (int) $p->charge_id, $back, 1.0);
        }
        foreach (Entry::where('receipt_id', $r->id)->selectRaw('account, fund, head, kind, group_id, party, sum(amount) as amount')->groupBy('account', 'fund', 'head', 'kind', 'group_id', 'party')->get() as $e) {
            if ((int) $e->amount !== 0) {
                Book::write(['day' => $at->format('Y-m-d'), 'account' => $e->account, 'fund' => $e->fund, 'head' => $e->head, 'kind' => $e->kind, 'amount' => -$e->amount, 'group_id' => $e->group_id, 'party' => $e->party, 'receipt_id' => $x->id, 'note' => 'বাতিল: '.$d['reason']]);
            }
        }
        foreach (Move::where('note', "receipt:$r->uuid")->get() as $m) {
            Move::create(['branch_id' => $m->branch_id, 'good' => $m->good, 'day' => $at->format('Y-m-d'), 'kind' => 'back', 'qty' => -$m->qty, 'price' => $m->price, 'student_id' => $m->student_id, 'member_id' => Tenant::member()?->id, 'note' => "receipt:$x->uuid"]);
        }
        Audits::note('receipt.cancel', $r->uuid, ['no' => $r->no, 'reason' => $d['reason'], 'by' => Approvals::$by]);

        return ['no' => $x->no];
    }

    private static function shareBack(Receipt $r, int $charge, Pay $back, float $part): void
    {
        foreach (Pay::where('receipt_id', $r->id)->where('charge_id', $charge)->get() as $p) {
            foreach (Share::where('ref', 'like', "pay:$p->uuid:%")->get() as $s) {
                Share::create(['member_id' => $s->member_id, 'group_id' => $s->group_id, 'period' => $s->period, 'kind' => $s->kind, 'amount' => -(int) round($s->amount * $part), 'base' => -(int) round($s->base * $part), 'rate' => $s->rate, 'ref' => "back:$back->uuid:$s->id", 'data' => $s->data]);
            }
        }
    }

    /** Part of the money goes back to the family, for a course that was left. The share of the teacher goes back in the same measure. */
    public function refund(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'charge' => 'required|uuid', 'amount' => 'required|integer|min:1', 'account' => 'required|string|max:60', 'reason' => 'required|string|min:3|max:300']);
        $c = Charge::with('student')->where('uuid', $d['charge'])->firstOrFail();
        $paid = (int) Pay::where('charge_id', $c->id)->sum('amount');
        $d['amount'] <= $paid || throw new Refused('TOO_MUCH', 'যত টাকা নেওয়া হয়েছে তার চেয়ে বেশি ফেরত দেওয়া যায় না।', 'You cannot give back more than was paid.');
        if ($wait = Approvals::pass('receipt.refund', "{$c->student->name}: {$c->label}, ফেরত ".Money::taka($d['amount']), $d, $d['reason'])) {
            return $wait;
        }
        $r = self::receipt(['uuid' => $d['uuid'], 'kind' => 'fee', 'family_id' => $c->student->family_id, 'student_id' => $c->student_id, 'total' => -$d['amount'], 'account' => $d['account'], 'data' => ['refund' => true, 'reason' => $d['reason']]], $at);
        $left = $d['amount'];
        foreach (Pay::where('charge_id', $c->id)->where('amount', '>', 0)->orderByDesc('id')->get() as $p) {
            $n = min($left, $p->amount);
            if ($n <= 0) {
                break;
            }
            $back = Pay::create(['receipt_id' => $r->id, 'charge_id' => $c->id, 'student_id' => $c->student_id, 'amount' => -$n]);
            foreach (Share::where('ref', 'like', "pay:$p->uuid:%")->get() as $s) {
                Share::create(['member_id' => $s->member_id, 'group_id' => $s->group_id, 'period' => $s->period, 'kind' => $s->kind, 'amount' => -(int) round($s->amount * $n / $p->amount), 'base' => -$n, 'rate' => $s->rate, 'ref' => "back:$back->uuid:$s->id", 'data' => $s->data]);
            }
            $left -= $n;
        }
        // Nobody owes again what was given back.
        Billing::change($c, -$d['amount'], 'left', $d['reason']);
        Book::write(['day' => $at->format('Y-m-d'), 'account' => Book::account($d['account']), 'head' => $c->head, 'kind' => 'fee', 'amount' => -$d['amount'], 'group_id' => $c->group_id, 'receipt_id' => $r->id, 'party' => $c->student->uuid, 'note' => 'ফেরত: '.$d['reason']]);
        Audits::note('receipt.refund', $c->uuid, ['amount' => $d['amount'], 'reason' => $d['reason']]);

        return ['no' => $r->no];
    }

    // ------------------------------------------------------------------ accounts

    /** An expense or another income. Above the limit of the institute it waits for somebody who may allow it. */
    public function voucher(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'side' => 'required|in:in,out', 'head' => 'required|string|max:60', 'amount' => 'required|integer|between:1,10000000000', 'account' => 'required|string|max:60', 'fund' => 'nullable|string|max:40', 'group' => 'nullable|uuid', 'note' => 'nullable|string|max:300', 'day' => 'nullable|date_format:Y-m-d|before_or_equal:today', 'to' => 'nullable|string|max:120', 'good' => 'nullable|uuid', 'qty' => 'nullable|numeric|min:0.001', 'file' => 'nullable|uuid']);
        Entry::byUuid($d['uuid']) && throw new Refused('THERE', 'ভাউচারটি আগেই লেখা হয়েছে।', 'This voucher is there already.');
        $fund = Book::fundId($d['fund'] ?? null);
        $limit = (int) Tenant::institute()->setting('voucher_limit');
        if ($d['side'] === 'out' && $limit > 0 && $d['amount'] > $limit && ($wait = Approvals::pass('entry.voucher', $d['head'].', '.Money::taka($d['amount']), $d + ['asked_by' => Tenant::member()?->uuid], $d['note'] ?? null))) {
            return $wait;
        }
        $d['side'] === 'out' && Book::mayPay($fund, $d['head'], $d['amount']);
        $by = isset($d['asked_by']) ? Member::byUuid($d['asked_by']) : Tenant::member();
        $no = 'V-'.Counter::next('voucher');
        Book::write(['uuid' => $d['uuid'], 'day' => $d['day'] ?? $at->format('Y-m-d'), 'account' => Book::into(Book::account($d['account']), $by), 'fund' => $fund, 'head' => $d['head'], 'kind' => $d['side'] === 'out' ? 'spend' : 'income', 'amount' => $d['side'] === 'out' ? -$d['amount'] : $d['amount'],
            'group_id' => isset($d['group']) ? Group::need($d['group'])->id : null, 'note' => $d['note'] ?? null, 'ref' => $no, 'data' => array_filter(['to' => $d['to'] ?? null, 'file' => $d['file'] ?? null, 'approved' => Approvals::$by])]);
        if (! empty($d['good'])) {
            Move::create(['branch_id' => Tenant::branch()->id, 'good' => Record::where('kind', 'good')->where('uuid', $d['good'])->firstOrFail()->uuid, 'day' => $d['day'] ?? $at->format('Y-m-d'), 'kind' => 'buy', 'qty' => $d['qty'] ?? 1, 'price' => (int) round($d['amount'] / ($d['qty'] ?? 1)), 'member_id' => $by?->id, 'note' => $no]);
        }

        return ['no' => $no];
    }

    public function undo(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'entry' => 'required|uuid', 'reason' => 'required|string|min:3|max:200']);
        $e = Entry::need($d['entry']);
        in_array($e->kind, ['spend', 'income', 'opening'], true) || throw new Refused('NOT_THIS', 'এই এন্ট্রি এখান থেকে বাতিল করা যায় না।', 'This entry cannot be taken back here.');
        Entry::where('undoes_id', $e->id)->exists() && throw new Refused('CANCELLED', 'এটি আগেই বাতিল হয়েছে।', 'This was taken back already.');
        if ($wait = Approvals::pass('entry.undo', "{$e->ref} {$e->head} বাতিল", $d, $d['reason'])) {
            return $wait;
        }
        Book::write(['uuid' => $d['uuid'], 'day' => $at->format('Y-m-d'), 'account' => $e->account, 'fund' => $e->fund, 'head' => $e->head, 'kind' => $e->kind, 'amount' => -$e->amount, 'group_id' => $e->group_id, 'undoes_id' => $e->id, 'ref' => $e->ref, 'note' => 'বাতিল: '.$d['reason']]);
        foreach (Move::where('note', $e->ref)->where('kind', 'buy')->get() as $m) {
            Move::create(['branch_id' => $m->branch_id, 'good' => $m->good, 'day' => $at->format('Y-m-d'), 'kind' => 'back', 'qty' => -$m->qty, 'price' => $m->price, 'member_id' => Tenant::member()?->id, 'note' => $e->ref.' বাতিল']);
        }

        return ['ok' => true];
    }

    /** From one account to another: cash into the bank, bKash into the bank, or the cash of a collector into the cash box. */
    public function move(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'from' => 'required|string|max:60', 'to' => 'required|string|max:60|different:from', 'amount' => 'required|integer|min:1', 'note' => 'nullable|string|max:200', 'slip' => 'nullable|string|max:60']);
        [$from, $to] = [Book::account($d['from']), Book::account($d['to'])];
        $hand = str_starts_with($from, 'hand:');
        if ($hand && $from === 'hand:'.Tenant::member()?->uuid && ! Tenant::member()->can('money')) {
            throw new Refused('RECEIVER', 'টাকা যিনি বুঝে নিচ্ছেন তিনি এটি নিশ্চিত করবেন।', 'Whoever receives the money has to confirm it.');
        }
        Book::balance($from) >= $d['amount'] || throw new Refused('EMPTY_ACCOUNT', 'এই হিসাবে এত টাকা নেই। আছে '.Money::taka(Book::balance($from)).'।', 'There is not that much in this account.');
        // Each fund keeps its own money wherever it lies.
        $left = $d['amount'];
        foreach (Entry::where('account', $from)->selectRaw('fund, sum(amount) as amount')->groupBy('fund')->havingRaw('sum(amount) > 0')->orderByRaw("case when fund = 'general' then 1 else 0 end")->get() as $f) {
            $n = min($left, (int) $f->amount);
            if ($n > 0) {
                foreach ([[$from, -$n], [$to, $n]] as $k => [$account, $amount]) {
                    Book::write(($k === 0 && $left === $d['amount'] ? ['uuid' => $d['uuid']] : []) + ['day' => $at->format('Y-m-d'), 'account' => $account, 'fund' => $f->fund, 'head' => $hand ? 'টাকা বুঝিয়ে দেওয়া' : 'হিসাব বদল', 'kind' => $hand ? 'hand' : 'move', 'amount' => $amount, 'ref' => $d['slip'] ?? null, 'note' => $d['note'] ?? null, 'data' => ['pair' => $d['uuid']]]);
                }
                $left -= $n;
            }
        }

        return ['ok' => true];
    }

    /** Between two funds: a reason and the yes of two people, always. */
    public function fund(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'from' => 'required|string|max:40', 'to' => 'required|string|max:40|different:from', 'account' => 'required|string|max:60', 'amount' => 'required|integer|min:1', 'reason' => 'required|string|min:10|max:300']);
        [$from, $to] = [Book::fundId($d['from']), Book::fundId($d['to'])];
        $name = fn (string $f): string => $f === 'general' ? 'সাধারণ' : Record::need($f)->data['name'];
        if ($wait = Approvals::pass('fund.move', "{$name($from)} ফান্ড থেকে {$name($to)} ফান্ডে ".Money::taka($d['amount']), $d, $d['reason'], 2)) {
            return $wait;
        }
        Book::balance(Book::account($d['account']), $from) >= $d['amount'] || throw new Refused('FUND_EMPTY', 'এই হিসাবে ওই ফান্ডের এত টাকা নেই।', 'There is not that much of this fund in this account.');
        foreach ([[$from, -$d['amount']], [$to, $d['amount']]] as $k => [$fund, $n]) {
            Book::write(($k === 0 ? ['uuid' => $d['uuid']] : []) + ['day' => $at->format('Y-m-d'), 'account' => $d['account'], 'fund' => $fund, 'head' => 'ফান্ড বদল', 'kind' => 'fund', 'amount' => $n, 'note' => $d['reason'], 'data' => ['pair' => $d['uuid'], 'approved' => Approvals::$by]]);
        }
        Audits::note('fund.move', $d['uuid'], ['from' => $name($from), 'to' => $name($to), 'amount' => $d['amount'], 'reason' => $d['reason'], 'by' => Approvals::$by]);

        return ['ok' => true];
    }

    public function opening(array $d): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'account' => 'required|string|max:60', 'fund' => 'nullable|string|max:40', 'amount' => 'required|integer']);
        Book::write(['uuid' => $d['uuid'], 'account' => Book::account($d['account']), 'fund' => Book::fundId($d['fund'] ?? null), 'head' => 'শুরুর টাকা', 'kind' => 'opening', 'amount' => $d['amount']]);

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ donations, sales, pocket money

    public function donate(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'no' => 'nullable|string|max:24', 'donor' => 'nullable|uuid', 'name' => 'nullable|string|max:120', 'phone' => 'nullable|string|max:20', 'fund' => 'required|string|max:40', 'amount' => 'required|integer|min:1', 'account' => 'required|string|max:60', 'trx' => 'nullable|string|max:80', 'from' => 'nullable|in:হাতে হাতে,দানবাক্স,মাহফিল,ফসল,কুরবানির চামড়া,মাসিক চাঁদা,স্পন্সর', 'month' => 'nullable|date_format:Y-m', 'note' => 'nullable|string|max:200', 'pledge' => 'nullable|uuid', 'hidden' => 'nullable|boolean']);
        $fund = Book::fundId($d['fund']);
        $donor = isset($d['donor']) ? Record::where('kind', 'donor')->where('uuid', $d['donor'])->firstOrFail() : null;
        $r = self::receipt(['uuid' => $d['uuid'], 'kind' => 'donation', 'donor' => $donor?->uuid, 'total' => $d['amount'], 'account' => Book::account($d['account']), 'trx' => $d['trx'] ?? null,
            'data' => ['name' => $donor->data['name'] ?? $d['name'] ?? 'নাম প্রকাশে অনিচ্ছুক', 'phone' => $donor->data['phone'] ?? $d['phone'] ?? null, 'hidden' => (bool) ($donor->data['hidden'] ?? $d['hidden'] ?? false), 'fund' => $fund, 'from' => $d['from'] ?? 'হাতে হাতে', 'month' => $d['month'] ?? null, 'note' => $d['note'] ?? null]], $at, $d['no'] ?? null);
        Book::write(['day' => $at->format('Y-m-d'), 'account' => Book::into($d['account'], Tenant::member()), 'fund' => $fund, 'head' => $d['from'] ?? 'হাতে হাতে', 'kind' => 'donation', 'amount' => $d['amount'], 'receipt_id' => $r->id, 'party' => $donor?->uuid]);
        isset($d['pledge']) && Record::where('kind', 'pledge')->where('uuid', $d['pledge'])->firstOrFail()->update(['state' => 'done']);

        return ['no' => $r->no, 'token' => $r->token];
    }

    /** Books, exercise books, dresses and sheets: paid now, or written on the account of the student. */
    public function sell(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'no' => 'nullable|string|max:24', 'student' => 'nullable|uuid', 'later' => 'nullable|boolean', 'account' => 'required|string|max:60', 'lines' => 'required|array|min:1|max:60', 'lines.*.good' => 'required|uuid', 'lines.*.qty' => 'required|numeric|min:0.001', 'lines.*.price' => 'required|integer|min:0']);
        $s = isset($d['student']) ? Student::need($d['student']) : null;
        $total = (int) array_sum(array_map(fn (array $l): float => round($l['qty'] * $l['price']), $d['lines']));
        $names = array_map(fn (array $l): array => ['name' => Record::where('kind', 'good')->where('uuid', $l['good'])->firstOrFail()->data['name'], 'qty' => $l['qty'], 'price' => $l['price']], $d['lines']);
        foreach ($d['lines'] as $l) {
            Move::create(['branch_id' => Tenant::branch()->id, 'good' => $l['good'], 'day' => $at->format('Y-m-d'), 'kind' => 'sell', 'qty' => -$l['qty'], 'price' => $l['price'], 'student_id' => $s?->id, 'member_id' => Tenant::member()?->id, 'note' => "receipt:{$d['uuid']}"]);
        }
        if ($d['later'] ?? false) {
            $s ?? throw new Refused('STUDENT', 'বাকিতে দিতে শিক্ষার্থী বাছুন।', 'Choose the student who pays later.');
            $e = Enrolment::where('student_id', $s->id)->latest('id')->firstOrFail();
            Billing::charge($e, 'book', 'sale-'.$d['uuid'], implode(', ', array_column($names, 'name')), $total, $at->format('Y-m-d'), ['goods' => $names], 0);

            return ['later' => true];
        }
        $r = self::receipt(['uuid' => $d['uuid'], 'kind' => 'sale', 'family_id' => $s?->family_id, 'student_id' => $s?->id, 'total' => $total, 'account' => Book::account($d['account']), 'data' => ['goods' => $names]], $at, $d['no'] ?? null);
        Book::write(['day' => $at->format('Y-m-d'), 'account' => Book::into($d['account'], Tenant::member()), 'head' => 'বিক্রি', 'kind' => 'sale', 'amount' => $total, 'receipt_id' => $r->id, 'party' => $s?->uuid]);

        return ['no' => $r->no, 'token' => $r->token];
    }

    /** Stock without money: counted, used, given away. */
    public function stock(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'good' => 'required|uuid', 'kind' => 'required|in:use,give,count', 'qty' => 'required|numeric', 'student' => 'nullable|uuid', 'note' => 'nullable|string|max:200']);
        $good = Record::where('kind', 'good')->where('uuid', $d['good'])->firstOrFail();
        $have = (float) Move::where('good', $good->uuid)->sum('qty');
        Move::create(['uuid' => $d['uuid'], 'branch_id' => Tenant::branch()->id, 'good' => $good->uuid, 'day' => $at->format('Y-m-d'), 'kind' => $d['kind'], 'qty' => $d['kind'] === 'count' ? $d['qty'] - $have : -abs($d['qty']), 'student_id' => isset($d['student']) ? Student::need($d['student'])->id : null, 'member_id' => Tenant::member()?->id, 'note' => $d['note'] ?? null]);

        return ['ok' => true];
    }

    /** Money a student leaves with the office. It is theirs, so it can never go below zero. */
    public function pocket(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'no' => 'nullable|string|max:24', 'student' => 'required|uuid', 'side' => 'required|in:in,out', 'amount' => 'required|integer|min:1', 'account' => 'required|string|max:60', 'note' => 'nullable|string|max:200']);
        $s = Student::need($d['student']);
        $n = $d['side'] === 'in' ? $d['amount'] : -$d['amount'];
        $have = (int) Entry::where('kind', 'pocket')->where('party', $s->uuid)->sum('amount');
        $have + $n >= 0 || throw new Refused('POCKET', 'জমা আছে মাত্র '.Money::taka($have).'।', 'There is not that much kept for this student.');
        $r = $d['side'] === 'in' ? self::receipt(['uuid' => $d['uuid'], 'kind' => 'pocket', 'family_id' => $s->family_id, 'student_id' => $s->id, 'total' => $n, 'account' => Book::account($d['account'])], $at, $d['no'] ?? null) : null;
        Book::write(['day' => $at->format('Y-m-d'), 'account' => Book::into($d['account'], Tenant::member()), 'head' => 'ছাত্রের জমা', 'kind' => 'pocket', 'amount' => $n, 'party' => $s->uuid, 'receipt_id' => $r?->id, 'note' => $d['note'] ?? null]);

        return ['no' => $r?->no, 'have' => $have + $n];
    }

    // ------------------------------------------------------------------ wages

    public static function advanceOf(Member $m): int
    {
        return -(int) Entry::where('kind', 'advance')->where('party', $m->uuid)->sum('amount');
    }

    /** The slips of a month: basic and allowances, less unpaid leave and what was taken ahead. A slip that is there stays. */
    public function wages(array $d): array
    {
        $d = In::check($d, ['month' => 'required|date_format:Y-m', 'bonus' => 'nullable|integer|between:0,300', 'bonus_name' => 'nullable|string|max:80']);
        [$first, $last] = [CarbonImmutable::parse($d['month'].'-01'), CarbonImmutable::parse($d['month'].'-01')->endOfMonth()];
        $made = 0;
        foreach (Member::whereIn('role', Member::STAFF)->where('is_active', true)->get() as $m) {
            $pay = $m->data['pay'] ?? [];
            if (($pay['basic'] ?? 0) <= 0 || Record::where('kind', 'payslip')->where('ref', $m->uuid)->where('day', $first->format('Y-m-d'))->where('is_active', true)->exists()) {
                continue;
            }
            $lines = [['মূল বেতন', (int) $pay['basic']]];
            foreach ($pay['more'] ?? [] as $x) {
                $lines[] = [$x['name'], (int) $x['amount']];
            }
            ($d['bonus'] ?? 0) > 0 && $lines[] = [($d['bonus_name'] ?? null) ?: 'উৎসব ভাতা', (int) round($pay['basic'] * $d['bonus'] / 100)];
            $off = 0;
            foreach (Record::where('kind', 'staffleave')->where('ref', $m->uuid)->where('state', 'yes')->get() as $l) {
                if (($l->data['type'] ?? '') === 'বিনা বেতন') {
                    [$a, $b] = [max($l->data['from'], $first->format('Y-m-d')), min($l->data['to'], $last->format('Y-m-d'))];
                    $off += $a <= $b ? (int) CarbonImmutable::parse($a)->diffInDays($b) + 1 : 0;
                }
            }
            $off > 0 && $lines[] = ['বিনা বেতনের ছুটি, '.Money::digits((string) $off).' দিন', -(int) round($pay['basic'] / $last->day * $off)];
            foreach ($pay['less'] ?? [] as $x) {
                $lines[] = [$x['name'], -(int) $x['amount']];
            }
            $sum = array_sum(array_column($lines, 1));
            $advance = min(self::advanceOf($m), (int) ($pay['advance_cut'] ?? PHP_INT_MAX), max(0, $sum));
            Record::create(['kind' => 'payslip', 'ref' => $m->uuid, 'day' => $first->format('Y-m-d'), 'state' => 'made', 'branch_id' => $m->branch_id, 'member_id' => Tenant::member()?->id, 'data' => ['member' => $m->uuid, 'month' => $d['month'], 'lines' => $lines, 'advance' => $advance, 'net' => $sum - $advance]]);
            $made++;
        }

        return ['made' => $made];
    }

    public function wage(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'slip' => 'required|uuid', 'account' => 'required|string|max:60']);
        $r = Record::where('kind', 'payslip')->where('uuid', $d['slip'])->firstOrFail();
        $r->state === 'made' || throw new Refused('PAID', 'এই বেতন আগেই দেওয়া হয়েছে।', 'This was paid already.');
        $row = ['day' => $at->format('Y-m-d'), 'account' => Book::account($d['account']), 'party' => $r->data['member'], 'note' => Billing::monthName($r->data['month'])];
        Book::write(['uuid' => $d['uuid'], 'head' => 'বেতন ও ভাতা', 'kind' => 'wage', 'amount' => -($r->data['net'] + $r->data['advance'])] + $row);
        $r->data['advance'] > 0 && Book::write(['head' => 'অগ্রিম', 'kind' => 'advance', 'amount' => $r->data['advance']] + $row);
        $r->update(['state' => 'paid', 'data' => ['paid_on' => $at->format('Y-m-d'), 'account' => $d['account']] + $r->data]);

        return ['ok' => true];
    }

    /** Money ahead for staff, or what a teacher has earned. */
    public function staffPay(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'member' => 'required|uuid', 'kind' => 'required|in:advance,share', 'amount' => 'required|integer|min:1', 'account' => 'required|string|max:60', 'note' => 'nullable|string|max:200']);
        $m = Member::need($d['member']);
        if ($d['kind'] === 'share') {
            $d['amount'] <= Shares::balance($m) || throw new Refused('TOO_MUCH', 'পাওনার চেয়ে বেশি। পাওনা আছে '.Money::taka(Shares::balance($m)).'। বেশি দিলে অগ্রিম হিসেবে লিখুন।', 'That is more than was earned.');
            Share::create(['member_id' => $m->id, 'period' => $at->format('Y-m'), 'kind' => 'paid', 'amount' => -$d['amount'], 'ref' => 'paid:'.$d['uuid']]);
        }
        Book::write(['uuid' => $d['uuid'], 'day' => $at->format('Y-m-d'), 'account' => Book::account($d['account']), 'head' => $d['kind'] === 'share' ? 'শিক্ষকের ভাগ' : 'অগ্রিম', 'kind' => $d['kind'], 'amount' => -$d['amount'], 'party' => $m->uuid, 'note' => $d['note'] ?? null]);

        return ['ok' => true];
    }

    public function shares(array $d): array
    {
        return ['made' => Shares::run(In::check($d, ['month' => 'required|date_format:Y-m'])['month'])];
    }

    /** The accountant has looked at something two phones did. Money paid twice may stay ahead or go back. */
    public function conflict(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'conflict' => 'required|uuid', 'how' => 'required|in:keep,back', 'account' => 'required_if:how,back|nullable|string|max:60', 'note' => 'nullable|string|max:300']);
        $c = Conflict::need($d['conflict']);
        $c->fixed_at === null || throw new Refused('DECIDED', 'এটি আগেই মেটানো হয়েছে।', 'This was settled already.');
        if ($c->reason === 'PAID_TWICE' && $d['how'] === 'back') {
            $s = Student::need($c->data['student']);
            $n = min((int) $c->data['amount'], Book::advance($s->id));
            $n > 0 || throw new Refused('USED', 'এই অগ্রিম ইতিমধ্যে পরের বিলে কাটা গেছে।', 'This money was used for a later bill already.');
            if ($wait = Approvals::pass('conflict.fix', "{$s->name}: দুইবার নেওয়া ".Money::taka($n).' ফেরত', $d, $c->bn)) {
                return $wait;
            }
            $r = self::receipt(['uuid' => $d['uuid'], 'kind' => 'fee', 'family_id' => $s->family_id, 'student_id' => $s->id, 'total' => -$n, 'account' => $d['account'], 'data' => ['refund' => true, 'reason' => 'দুইবার নেওয়া হয়েছিল']], $at);
            Pay::create(['receipt_id' => $r->id, 'student_id' => $s->id, 'amount' => -$n]);
            Book::write(['day' => $at->format('Y-m-d'), 'account' => Book::account($d['account']), 'head' => 'advance', 'kind' => 'fee', 'amount' => -$n, 'receipt_id' => $r->id, 'party' => $s->uuid, 'note' => 'দুইবার নেওয়া টাকা ফেরত']);
        }
        $c->update(['fixed_at' => now(), 'fixed_note' => $d['note'] ?? ($d['how'] === 'keep' ? 'অগ্রিম হিসেবে থাকল' : 'ফেরত দেওয়া হলো')]);

        return ['ok' => true];
    }
}
