<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Approval;
use App\Models\Branch;
use App\Models\Charge;
use App\Models\Enrolment;
use App\Models\Entry;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Lesson;
use App\Models\Member;
use App\Models\Move;
use App\Models\Paper;
use App\Models\Receipt;
use App\Models\Recite;
use App\Models\Record;
use App\Models\Result;
use App\Models\Share;
use App\Models\Sheet;
use App\Models\StaffDay;
use App\Models\Student;
use App\Support\Defaults;
use App\Support\Modules;
use App\Support\Money;
use App\Support\Reach;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Lists for the screen, for paper and for Excel: a title, columns and rows. Every number is counted from the books when it is asked for. */
class Reports
{
    /** name => [title, right, part, what it asks for] */
    public const ALL = [
        'collection' => ['আদায়ের তালিকা', 'fees', 'fees', ['from', 'to']], 'heads' => ['খাত অনুযায়ী আদায়', 'fees', 'fees', ['from', 'to']], 'collectors' => ['আদায়কারীর দিনশেষের হিসাব', 'fees', 'fees', ['from', 'to']],
        'dues' => ['বাকির তালিকা', 'fees', 'fees', ['group']], 'discounts' => ['ছাড়ের তালিকা', 'fees', 'fees', ['from', 'to']], 'bills' => ['মাসের বিল ও আদায়', 'fees', 'fees', ['month']],
        'incomes' => ['আয়-ব্যয়', 'reports', 'accounts', ['from', 'to']], 'cashbook' => ['ক্যাশ বই ও ব্যাংক বই', 'money', 'accounts', ['from', 'to', 'account']], 'budget' => ['বাজেট ও খরচ', 'reports', 'accounts', ['year']], 'reconcile' => ['ব্যাংক হিসাব মেলানো', 'money', 'accounts', ['to', 'account']],
        'funds' => ['ফান্ডের হিসাব', 'reports', 'funds', ['from', 'to']], 'donors' => ['দাতার বার্ষিক রিপোর্ট', 'donate', 'funds', ['year']], 'donations' => ['দানের উৎস', 'donate', 'funds', ['from', 'to']], 'pledges' => ['মাসিক চাঁদার বাকি', 'donate', 'funds', ['month']],
        'attendance' => ['হাজিরার শতাংশ', 'attend', 'attendance', ['from', 'to', 'group']], 'absent' => ['অনুপস্থিতির তালিকা', 'attend', 'attendance', ['from', 'to', 'group']], 'risk' => ['ঝরে পড়ার ঝুঁকি', 'students', 'attendance', []],
        'students' => ['শিক্ষার্থীর তালিকা', 'students', null, ['group']], 'counts' => ['শ্রেণি অনুযায়ী সংখ্যা', 'students', null, []], 'old' => ['প্রাক্তন শিক্ষার্থী', 'students', null, []],
        'tabulation' => ['ট্যাবুলেশন শিট', 'exams,teach', 'exams', ['exam', 'group']], 'weak' => ['দুর্বল বিষয়', 'exams,teach', 'exams', ['exam', 'group']], 'merit' => ['সম্মিলিত মেধাতালিকা', 'exams,teach', 'exams', ['exam']], 'admit' => ['উপস্থিতির শর্ত ও প্রবেশপত্র', 'exams', 'exams', ['exam', 'group']],
        'hifz' => ['হিফজের অগ্রগতি', 'hifz', 'hifz', ['group']], 'staff' => ['শিক্ষক ও স্টাফের হাজিরা', 'staff', 'staff', ['from', 'to']], 'timely' => ['সময়মতো কাজের রিপোর্ট', 'staff', 'staff', ['from', 'to']], 'wages' => ['বেতনের শিট', 'money', 'staff', ['month']],
        'profit' => ['ব্যাচের লাভ', 'reports', 'batches', ['from', 'to']], 'shares' => ['শিক্ষকের পাওনা', 'money', 'shares', ['month']], 'sources' => ['কোন উৎস থেকে কত ভর্তি', 'leads', 'leads', ['from', 'to']], 'seats' => ['আসন ও কম ভরা ব্যাচ', 'reports', 'batches', []],
        'meals' => ['মিল ও খরচ', 'hostel', 'hostel', ['month']], 'stock' => ['স্টকের তালিকা', 'store', 'store', []], 'sales' => ['বিক্রির হিসাব', 'store', 'store', ['from', 'to']], 'branches' => ['শাখার তুলনা', 'reports', null, ['from', 'to']], 'board' => ['বোর্ড ফরম পূরণ', 'exams', 'board', []],
    ];

    /** @param array<string, mixed> $q @return array<string, mixed> */
    public function make(string $name, array $q): array
    {
        [$title, $rights, $part] = self::ALL[$name] ?? throw new Refused('NOT_FOUND', 'রিপোর্টটি পাওয়া যায়নি।', 'There is no such report.', 404);
        $me = Tenant::member();
        $me === null || collect(explode(',', $rights))->contains(fn (string $r): bool => $me->can($r)) && ($part === null || Modules::has($part)) || Reach::no();
        $q += ['from' => today()->startOfMonth()->format('Y-m-d'), 'to' => today()->format('Y-m-d'), 'month' => today()->format('Y-m'), 'year' => (int) today()->format('Y')];
        $r = $this->$name($q);
        foreach ($r['columns'] as $i => $c) {
            $r['columns'][$i] = ['label' => $c[0], 'type' => $c[1] ?? 'text'];
        }

        return ['name' => $name, 'title' => $title, 'about' => $r['about'] ?? null, 'columns' => array_map(array_values(...), $r['columns']), 'rows' => array_values($r['rows']), 'sum' => $r['sum'] ?? self::sums($r['columns'], $r['rows']), 'note' => $r['note'] ?? null];
    }

    /** @param list<array{label: string, type: string}> $columns @param array<int, list<mixed>> $rows @return list<int|null>|null */
    private static function sums(array $columns, array $rows): ?array
    {
        $sum = array_map(fn (array $c, int $i) => $c['type'] === 'money' ? array_sum(array_column($rows, $i)) : null, $columns, array_keys($columns));

        return array_filter($sum, fn ($v): bool => $v !== null) ? $sum : null;
    }

    private static function group(?string $uuid): ?Group
    {
        return $uuid ? Reach::group(Group::need($uuid)) : null;
    }

    private static function called(?Group $g): string
    {
        return $g ? trim($g->name.' '.$g->section) : '';
    }

    private static function span(array $q): string
    {
        return Money::day(CarbonImmutable::parse($q['from'])).' থেকে '.Money::day(CarbonImmutable::parse($q['to']));
    }

    private static function entries(array $q)
    {
        return Entry::whereBetween('day', [$q['from'], $q['to']])->when(Tenant::seen(), fn ($x, $b) => $x->where('branch_id', $b));
    }

    public static function accountName(string $a): string
    {
        if (str_starts_with($a, 'hand:')) {
            return (Member::byUuid(substr($a, 5))?->name ?? '').'-এর হাতে';
        }
        if (str_starts_with($a, 'bank:')) {
            return collect((array) Tenant::institute()->setting('banks'))->firstWhere('id', substr($a, 5))['name'] ?? 'ব্যাংক';
        }

        return Defaults::ACCOUNTS[$a] ?? $a;
    }

    public static function fundName(string $f): string
    {
        return $f === 'general' ? 'সাধারণ' : (Record::byUuid($f)?->data['name'] ?? $f);
    }

    private static function headName(string $h, string $kind = 'fee'): string
    {
        return $h === 'advance' ? 'অগ্রিম' : ($kind === 'fee' ? Billing::head($h) : $h);
    }

    // ------------------------------------------------------------------ fees

    private function collection(array $q): array
    {
        $all = Receipt::with([])->whereBetween('day', [$q['from'], $q['to']])->when(Tenant::seen(), fn ($x, $b) => $x->where('branch_id', $b))->orderBy('id')->get();
        $names = Student::whereIn('id', $all->pluck('student_id')->filter())->pluck('name', 'id');
        $by = Member::whereIn('id', $all->pluck('member_id')->filter())->pluck('name', 'id');

        return ['about' => self::span($q), 'columns' => [['তারিখ', 'date'], ['রসিদ'], ['নাম'], ['ধরন'], ['মাধ্যম'], ['আদায়কারী'], ['টাকা', 'money']],
            'rows' => $all->map(fn (Receipt $r): array => [$r->day->format('Y-m-d'), $r->no, $names[$r->student_id] ?? $r->data['name'] ?? '', $r->cancels_id ? 'বাতিল' : (['fee' => 'ফি', 'donation' => 'দান', 'sale' => 'বিক্রি', 'pocket' => 'ছাত্রের জমা'][$r->kind] ?? $r->kind), self::accountName($r->account).($r->trx ? " ($r->trx)" : ''), $by[$r->member_id] ?? 'অনলাইন', $r->total])->all()];
    }

    private function heads(array $q): array
    {
        $rows = self::entries($q)->where('kind', 'fee')->selectRaw('head, group_id, sum(amount) as amount')->groupBy('head', 'group_id')->get();
        $g = Group::whereIn('id', $rows->pluck('group_id')->filter())->get()->keyBy('id');

        return ['about' => self::span($q), 'columns' => [['খাত'], ['দল'], ['টাকা', 'money']], 'rows' => $rows->map(fn ($r): array => [self::headName($r->head), self::called($g[$r->group_id] ?? null), (int) $r->amount])->sortBy(0)->values()->all()];
    }

    private function collectors(array $q): array
    {
        $rows = Receipt::whereBetween('day', [$q['from'], $q['to']])->selectRaw('member_id, account, count(*) as n, sum(total) as total')->groupBy('member_id', 'account')->get();
        $by = Member::whereIn('id', $rows->pluck('member_id')->filter())->get()->keyBy('id');

        return ['about' => self::span($q), 'columns' => [['আদায়কারী'], ['মাধ্যম'], ['রসিদ', 'int'], ['টাকা', 'money'], ['এখন হাতে আছে', 'money']], 'rows' => $rows->map(fn ($r): array => [$by[$r->member_id]->name ?? 'অনলাইন', self::accountName($r->account), (int) $r->n, (int) $r->total, $r->account === 'cash' && isset($by[$r->member_id]) ? Book::balance('hand:'.$by[$r->member_id]->uuid) : 0])->all()];
    }

    /** Who owes, how much and for how many months. For the office only: there is no public list. */
    private function dues(array $q): array
    {
        $g = self::group($q['group'] ?? null);
        $dues = Book::dues()->filter(fn (int $n): bool => $n !== 0);
        $charges = Charge::whereIn('id', $dues->keys())->where('due_on', '<=', today())->when($g, fn ($x) => $x->where('group_id', $g->id))->get()->groupBy('student_id');
        $s = Student::with('family')->whereIn('id', $charges->keys())->when(Tenant::seen(), fn ($x, $b) => $x->where('branch_id', $b))->get()->keyBy('id');
        $groups = Group::get()->keyBy('id');
        $promise = Record::where('kind', 'promise')->where('is_active', true)->latest('id')->get()->unique('student_id')->keyBy('student_id');
        $rows = $charges->filter(fn ($c, $id): bool => isset($s[$id]))->map(fn (Collection $c, int $id): array => [$s[$id]->code, $s[$id]->name, $c->pluck('group_id')->unique()->map(fn ($x) => self::called($groups[$x] ?? null))->implode(', '), $s[$id]->family?->phone, $c->filter(fn (Charge $x): bool => $dues[$x->id] > 0)->pluck('due_on')->map(fn ($d) => $d->format('Y-m'))->unique()->count(), $promise[$id]->data['on'] ?? null, (int) $c->sum(fn (Charge $x): int => $dues[$x->id])])
            ->filter(fn (array $r): bool => $r[6] > 0)->sortByDesc(6)->values()->all();

        return ['columns' => [['আইডি'], ['নাম'], ['দল'], ['মোবাইল'], ['কত মাস', 'int'], ['দেওয়ার কথা', 'date'], ['বাকি', 'money']], 'rows' => $rows, 'note' => 'এই তালিকা শুধু অফিসের জন্য। শিশুকে বা অন্যদের দেখাবেন না।'];
    }

    private function discounts(array $q): array
    {
        $c = Charge::with('student')->whereBetween('due_on', [$q['from'], $q['to']])->where('discount', '>', 0)->get()->map(fn (Charge $c): array => [$c->student->name, $c->label, implode(', ', array_column($c->data['why'] ?? [], 'reason')), $c->discount]);
        $x = DB::table('changes')->join('charges', 'charges.id', '=', 'changes.charge_id')->join('students', 'students.id', '=', 'charges.student_id')->where('changes.institute_id', Tenant::id())->whereBetween('changes.created_at', [$q['from'], $q['to'].' 23:59:59'])->where('changes.amount', '<', 0)->get(['students.name', 'charges.label', 'changes.reason', 'changes.amount'])->map(fn ($r): array => [$r->name, $r->label, $r->reason, -(int) $r->amount]);

        return ['about' => self::span($q), 'columns' => [['নাম'], ['বিল'], ['কারণ'], ['ছাড়', 'money']], 'rows' => $c->concat($x)->all()];
    }

    private function bills(array $q): array
    {
        $all = Charge::where('due_on', 'like', $q['month'].'%')->get();
        $dues = Book::dues($all->modelKeys());
        $g = Group::get()->keyBy('id');

        return ['about' => Billing::monthName($q['month']), 'columns' => [['দল'], ['বিল', 'int'], ['মোট', 'money'], ['ছাড়', 'money'], ['আদায়', 'money'], ['বাকি', 'money']], 'rows' => $all->groupBy('group_id')->map(function (Collection $c, $id) use ($g, $dues): array {
            $due = (int) $c->sum(fn (Charge $x): int => $dues[$x->id]);
            $less = (int) $c->sum('discount') - (int) DB::table('changes')->whereIn('charge_id', $c->modelKeys())->sum('amount');

            return [self::called($g[$id] ?? null), $c->count(), (int) $c->sum('amount'), $less, (int) $c->sum('amount') - $less - $due, $due];
        })->values()->all()];
    }

    // ------------------------------------------------------------------ accounts

    /** Moving money and keeping it for somebody is neither income nor expense. */
    private const REAL = ['fee', 'income', 'donation', 'sale', 'spend', 'wage', 'share', 'advance'];

    private function incomes(array $q): array
    {
        $rows = self::entries($q)->whereIn('kind', self::REAL)->selectRaw('kind, head, sum(amount) as amount')->groupBy('kind', 'head')->get()->map(fn ($r): array => [(int) $r->amount >= 0 && ! in_array($r->kind, ['spend', 'wage', 'share', 'advance'], true) ? 'আয়' : 'ব্যয়', self::headName($r->head, $r->kind), (int) $r->amount])->sortBy(fn (array $r): string => $r[0] === 'আয়' ? '0' : '1')->values();

        return ['about' => self::span($q), 'columns' => [['ধরন'], ['খাত'], ['আয়', 'money'], ['ব্যয়', 'money']], 'rows' => $rows->map(fn (array $r): array => [$r[0], $r[1], $r[0] === 'আয়' ? $r[2] : 0, $r[0] === 'আয়' ? 0 : -$r[2]])->all(), 'note' => 'হাতে থাকল '.Money::taka((int) $rows->sum(2))];
    }

    private function cashbook(array $q): array
    {
        $a = $q['account'] ?? 'cash';
        $start = (int) Entry::where('account', $a)->where('day', '<', $q['from'])->sum('amount');
        $now = $start;
        $rows = [[$q['from'], 'আগের জের', '', 0, 0, $start]];
        foreach (Entry::where('account', $a)->whereBetween('day', [$q['from'], $q['to']])->orderBy('day')->orderBy('id')->get() as $e) {
            $now += $e->amount;
            $rows[] = [$e->day->format('Y-m-d'), self::headName($e->head, $e->kind).($e->note ? ", $e->note" : ''), $e->ref ?? '', max(0, $e->amount), max(0, -$e->amount), $now];
        }

        return ['about' => self::accountName($a).', '.self::span($q), 'columns' => [['তারিখ', 'date'], ['বিবরণ'], ['ভাউচার'], ['জমা', 'money'], ['খরচ', 'money'], ['ব্যালেন্স', 'money']], 'rows' => $rows, 'sum' => [null, null, null, array_sum(array_column($rows, 3)), array_sum(array_column($rows, 4)), $now]];
    }

    private function budget(array $q): array
    {
        $y = (int) $q['year'];
        $real = Entry::whereBetween('day', ["$y-01-01", "$y-12-31"])->whereIn('kind', self::REAL)->get(['kind', 'head', 'amount'])->groupBy(fn (Entry $e): string => self::headName($e->head, $e->kind))->map(fn ($c): int => (int) $c->sum('amount'));

        return ['about' => Money::digits((string) $y), 'columns' => [['ধরন'], ['খাত'], ['বাজেট', 'money'], ['হয়েছে', 'money'], ['শতাংশ', 'percent']], 'rows' => Record::where('kind', 'budget')->where('is_active', true)->get()->filter(fn (Record $r): bool => (int) $r->data['year'] === $y)->map(function (Record $r) use ($real): array {
            $n = abs($real[$r->data['head']] ?? 0);

            return [$r->data['side'], $r->data['head'], (int) $r->data['amount'], $n, $r->data['amount'] > 0 ? round($n / $r->data['amount'] * 100) : 0];
        })->sortBy(0)->values()->all()];
    }

    /** The bank says one thing, the book another: what explains the difference. */
    private function reconcile(array $q): array
    {
        $a = $q['account'] ?? 'bank:'.(collect((array) Tenant::institute()->setting('banks'))->first()['id'] ?? '');
        $lines = Record::where('kind', 'bankline')->where('is_active', true)->where('day', '<=', $q['to'])->get()->filter(fn (Record $r): bool => $r->data['account'] === $a);
        $matched = $lines->map(fn (Record $r) => $r->data['entry'] ?? null)->filter()->all();
        $open = Entry::where('account', $a)->where('day', '<=', $q['to'])->whereNotIn('uuid', $matched)->orderBy('day')->get();
        $rows = $open->map(fn (Entry $e): array => [$e->day->format('Y-m-d'), 'বইয়ে আছে, ব্যাংকে মেলেনি', self::headName($e->head, $e->kind), (int) $e->amount])->concat($lines->filter(fn (Record $r): bool => empty($r->data['entry']))->map(fn (Record $r): array => [$r->day->format('Y-m-d'), 'ব্যাংকে আছে, বইয়ে নেই', $r->data['note'] ?? '', (int) $r->data['amount']]));
        $book = (int) Entry::where('account', $a)->where('day', '<=', $q['to'])->sum('amount');
        $bank = (int) $lines->sum(fn (Record $r): int => (int) $r->data['amount']);

        return ['about' => self::accountName($a).', '.Money::day(CarbonImmutable::parse($q['to'])).' পর্যন্ত', 'columns' => [['তারিখ', 'date'], ['কোথায়'], ['বিবরণ'], ['টাকা', 'money']], 'rows' => $rows->values()->all(), 'sum' => null, 'note' => 'বইয়ের ব্যালেন্স '.Money::taka($book).', ব্যাংকের বিবরণীর ব্যালেন্স '.Money::taka($bank).', পার্থক্য '.Money::taka($book - $bank)];
    }

    private function funds(array $q): array
    {
        $ids = Record::where('kind', 'fund')->get()->pluck('uuid')->prepend('general');

        return ['about' => self::span($q), 'columns' => [['ফান্ড'], ['আগের জের', 'money'], ['আয়', 'money'], ['ব্যয়', 'money'], ['ব্যালেন্স', 'money'], ['যে খাতে খরচ করা যায়']], 'rows' => $ids->map(function (string $f) use ($q): array {
            $e = Entry::where('fund', $f)->whereBetween('day', [$q['from'], $q['to']])->whereNotIn('kind', ['move', 'hand']);
            $before = (int) Entry::where('fund', $f)->where('day', '<', $q['from'])->sum('amount');
            [$in, $out] = [(int) (clone $e)->where('amount', '>', 0)->sum('amount'), (int) (clone $e)->where('amount', '<', 0)->sum('amount')];

            return [self::fundName($f), $before, $in, -$out, $before + $in + $out, $f === 'general' ? '' : (Record::byUuid($f)?->data['heads'] ?? '')];
        })->all()];
    }

    private function donors(array $q): array
    {
        $y = (int) $q['year'];
        $all = Receipt::where('kind', 'donation')->whereBetween('day', ["$y-01-01", "$y-12-31"])->get();
        $d = Record::where('kind', 'donor')->get()->keyBy('uuid');

        return ['about' => Money::digits((string) $y), 'columns' => [['দাতা'], ['মোবাইল'], ['কতবার', 'int'], ['টাকা', 'money']], 'rows' => $all->groupBy(fn (Receipt $r): string => $r->donor ?? '-'.($r->data['name'] ?? ''))->map(function (Collection $c, string $k) use ($d): array {
            $donor = $d[$k] ?? null;
            $hidden = $donor->data['hidden'] ?? $c->first()->data['hidden'] ?? false;

            return [$hidden ? 'নাম গোপন' : ($donor->data['name'] ?? $c->first()->data['name'] ?? ''), $hidden ? '' : ($donor->data['phone'] ?? $c->first()->data['phone'] ?? ''), $c->where('total', '>', 0)->count(), (int) $c->sum('total')];
        })->sortByDesc(3)->values()->all()];
    }

    private function donations(array $q): array
    {
        return ['about' => self::span($q), 'columns' => [['উৎস'], ['ফান্ড'], ['টাকা', 'money']], 'rows' => self::entries($q)->where('kind', 'donation')->selectRaw('head, fund, sum(amount) as amount')->groupBy('head', 'fund')->get()->map(fn ($r): array => [$r->head, self::fundName($r->fund), (int) $r->amount])->all()];
    }

    private function pledges(array $q): array
    {
        $paid = Receipt::where('kind', 'donation')->where('data->month', $q['month'])->get()->groupBy('donor')->map(fn ($c): int => (int) $c->sum('total'));

        return ['about' => Billing::monthName($q['month']), 'columns' => [['দাতা'], ['মোবাইল'], ['মাসিক', 'money'], ['দিয়েছেন', 'money'], ['বাকি', 'money']], 'rows' => Record::where('kind', 'donor')->where('is_active', true)->get()->filter(fn (Record $r): bool => ($r->data['monthly'] ?? 0) > 0 && substr($r->data['since'] ?? '2000-01', 0, 7) <= $q['month'])->map(fn (Record $r): array => [$r->data['name'], $r->data['phone'] ?? '', (int) $r->data['monthly'], $paid[$r->uuid] ?? 0, max(0, $r->data['monthly'] - ($paid[$r->uuid] ?? 0))])->sortByDesc(4)->values()->all()];
    }

    // ------------------------------------------------------------------ attendance

    /** @return Collection<int, array{e: Enrolment, P: int, L: int, A: int, E: int, G: int, days: int, row: int}> */
    private static function marks(array $q, ?Group $g): Collection
    {
        $ids = Reach::groups();
        $sheets = Sheet::where('slot', '')->whereBetween('day', [$q['from'], $q['to']])->when($g, fn ($x) => $x->where('group_id', $g->id))->when($ids !== null, fn ($x) => $x->whereIn('group_id', $ids))->orderBy('day')->get();
        $on = Enrolment::with('student.family', 'group')->whereIn('group_id', $sheets->pluck('group_id')->unique())->whereIn('state', ['active', 'paused'])->get()->keyBy('uuid');
        $sum = [];
        foreach ($sheets as $s) {
            foreach ($s->marks as $u => $m) {
                if (isset($on[$u])) {
                    $sum[$u] ??= ['e' => $on[$u], 'P' => 0, 'L' => 0, 'A' => 0, 'E' => 0, 'G' => 0, 'days' => 0, 'row' => 0];
                    $sum[$u][$m[0]]++;
                    $sum[$u]['days']++;
                    $sum[$u]['row'] = $m[0] === 'A' ? $sum[$u]['row'] + 1 : 0;
                }
            }
        }

        return collect($sum);
    }

    private function attendance(array $q): array
    {
        return ['about' => self::span($q), 'columns' => [['দল'], ['রোল', 'int'], ['নাম'], ['দিন', 'int'], ['উপস্থিত', 'int'], ['দেরি', 'int'], ['ছুটি', 'int'], ['অনুপস্থিত', 'int'], ['শতাংশ', 'percent']], 'rows' => self::marks($q, self::group($q['group'] ?? null))->map(fn (array $m): array => [self::called($m['e']->group), $m['e']->roll, $m['e']->student->name, $m['days'], $m['P'] + $m['G'], $m['L'], $m['E'], $m['A'], $m['days'] ? round(($m['P'] + $m['L'] + $m['G']) / $m['days'] * 100) : 0])->sortBy([[0, 'asc'], [1, 'asc']])->values()->all()];
    }

    private function absent(array $q): array
    {
        return ['about' => self::span($q), 'columns' => [['নাম'], ['দল'], ['মোবাইল'], ['অনুপস্থিত', 'int'], ['টানা', 'int']], 'rows' => self::marks($q, self::group($q['group'] ?? null))->filter(fn (array $m): bool => $m['A'] > 0)->map(fn (array $m): array => [$m['e']->student->name, self::called($m['e']->group), $m['e']->student->family?->phone, $m['A'], $m['row']])->sortByDesc(3)->values()->all()];
    }

    /** Away for days in a row, months unpaid, marks that fall: whoever has any of it, the most worrying first. */
    private function risk(array $q): array
    {
        $i = Tenant::institute();
        $marks = self::marks(['from' => today()->subDays(30)->format('Y-m-d'), 'to' => today()->format('Y-m-d')], null)->groupBy(fn (array $m): int => $m['e']->student_id);
        $dues = Book::dues()->filter(fn (int $n): bool => $n > 0);
        $months = Charge::whereIn('id', $dues->keys())->where('due_on', '<', today())->get()->groupBy('student_id')->map(fn ($c): int => $c->map(fn (Charge $x): string => $x->due_on->format('Y-m'))->unique()->count());
        $fall = Result::with('exam')->whereHas('exam', fn ($x) => $x->where('state', 'published'))->where('full', '>', 0)->latest('id')->get()->groupBy('student_id')->map(fn (Collection $c): float => $c->count() > 1 ? round($c[0]->total / $c[0]->full * 100 - $c[1]->total / $c[1]->full * 100, 1) : 0.0);
        $rows = [];
        foreach (Student::with('family')->where('state', 'active')->when(Tenant::seen(), fn ($x, $b) => $x->where('branch_id', $b))->get() as $s) {
            $row = (int) (($marks[$s->id] ?? collect())->max('row') ?? 0);
            $m = $months[$s->id] ?? 0;
            $f = $fall[$s->id] ?? 0;
            $why = array_filter([$row >= $i->setting('risk_days') ? 'টানা '.Money::digits((string) $row).' দিন অনুপস্থিত' : null, $m >= $i->setting('risk_months') ? Money::digits((string) $m).' মাসের বাকি' : null, $f <= -10 ? 'নম্বর কমেছে '.Money::digits((string) abs($f)).' শতাংশ' : null]);
            $why && $rows[] = [$s->name, $s->family?->phone, implode(', ', $why), count($why), $s->uuid];
        }
        usort($rows, fn (array $a, array $b): int => $b[3] <=> $a[3]);

        return ['columns' => [['নাম'], ['মোবাইল'], ['কারণ'], ['কয়টি লক্ষণ', 'int']], 'rows' => array_map(fn (array $r): array => $r, $rows), 'note' => 'এটি অনুমান, সিদ্ধান্ত নয়। আগে অভিভাবকের সাথে কথা বলুন।'];
    }

    // ------------------------------------------------------------------ people

    private function students(array $q): array
    {
        $g = self::group($q['group'] ?? null);

        return ['about' => self::called($g), 'columns' => [['দল'], ['রোল', 'int'], ['আইডি'], ['নাম'], ['পিতা'], ['মাতা'], ['মোবাইল'], ['জন্ম তারিখ', 'date'], ['রক্ত'], ['ঠিকানা']], 'rows' => Enrolment::with('student.family', 'group')->whereIn('state', ['active', 'paused'])->when($g, fn ($x) => $x->where('group_id', $g->id))->when(Tenant::seen(), fn ($x, $b) => $x->whereIn('group_id', Group::where('branch_id', $b)->select('id')))->get()->sortBy([['group.sort', 'asc'], ['group_id', 'asc'], ['roll', 'asc']])->map(fn (Enrolment $e): array => [self::called($e->group), $e->roll, $e->student->code, $e->student->name, $e->student->family?->data['father'] ?? '', $e->student->family?->data['mother'] ?? '', $e->student->family?->phone, $e->student->born_on?->format('Y-m-d'), $e->student->data['blood'] ?? '', $e->student->family?->address])->values()->all()];
    }

    private function counts(array $q): array
    {
        $on = Enrolment::with('student')->whereIn('state', ['active', 'paused'])->get()->groupBy('group_id');

        return ['columns' => [['দল'], ['ছেলে', 'int'], ['মেয়ে', 'int'], ['মোট', 'int'], ['আসন', 'int']], 'rows' => Group::where('state', 'active')->when(Tenant::seen(), fn ($x, $b) => $x->where('branch_id', $b))->orderBy('sort')->get()->map(fn (Group $g): array => [self::called($g), ($on[$g->id] ?? collect())->where('student.gender', 'm')->count(), ($on[$g->id] ?? collect())->where('student.gender', 'f')->count(), ($on[$g->id] ?? collect())->count(), $g->seats])->all()];
    }

    private function old(array $q): array
    {
        return ['columns' => [['আইডি'], ['নাম'], ['মোবাইল'], ['শেষ দল'], ['ছেড়েছে', 'date']], 'rows' => Student::with('family')->whereIn('state', ['old', 'gone'])->get()->map(function (Student $s): array {
            $e = Enrolment::with('group')->where('student_id', $s->id)->latest('id')->first();

            return [$s->code, $s->name, $s->family?->phone, self::called($e?->group), $e?->left_on?->format('Y-m-d')];
        })->all()];
    }

    // ------------------------------------------------------------------ exams

    private function tabulation(array $q): array
    {
        $exam = Exam::need($q['exam'] ?? null);
        $g = self::group($q['group'] ?? $exam->data['groups'][0]);
        $all = Result::with('student')->where('exam_id', $exam->id)->where('group_id', $g->id)->orderByRaw('place is null')->orderBy('place')->get();
        $subjects = $all->flatMap(fn (Result $r): array => array_column($r->data['subjects'], 'name'))->unique()->values();

        return ['about' => "$exam->name, ".self::called($g), 'columns' => [['রোল', 'int'], ['নাম'], ...$subjects->map(fn (string $s): array => [$s])->all(), ['মোট', 'num'], ['GPA', 'num'], ['গ্রেড'], ['ক্রম', 'int']], 'rows' => $all->map(function (Result $r) use ($subjects): array {
            $by = collect($r->data['subjects'])->keyBy('name');

            return [$r->data['roll'], $r->student->name, ...$subjects->map(fn (string $s): string => isset($by[$s]) ? ($by[$s]['got'] === null ? 'অনু.' : Money::digits(rtrim(rtrim(number_format($by[$s]['got'], 2, '.', ''), '0'), '.')).($by[$s]['grade'] ? " ({$by[$s]['grade']})" : '')) : '')->all(), $r->total, $r->gpa, $r->grade, $r->place];
        })->all()];
    }

    /** Subjects where help is needed: failed, or under 45 percent. */
    private function weak(array $q): array
    {
        $exam = Exam::need($q['exam'] ?? null);
        $g = self::group($q['group'] ?? null);
        $ids = Reach::groups();
        $rows = [];
        foreach (Result::with('student')->where('exam_id', $exam->id)->when($g, fn ($x) => $x->where('group_id', $g->id))->when($ids !== null, fn ($x) => $x->whereIn('group_id', $ids))->get() as $r) {
            foreach ($r->data['subjects'] as $s) {
                $p = $s['full'] > 0 ? ($s['got'] ?? 0) / $s['full'] * 100 : 0;
                if ($s['fail'] || ($r->exam->data['grading']['way'] !== 'remark' && $p < 45)) {
                    $care = Record::where('kind', 'care')->where('student_id', $r->student_id)->where('is_active', true)->get()->first(fn (Record $c): bool => $c->data['subject'] === $s['name']);
                    $rows[] = [$r->student->name, $s['name'], $s['got'], $s['full'], round($p), $care ? 'চলছে' : 'পরিকল্পনা নেই', $r->student->uuid];
                }
            }
        }
        usort($rows, fn (array $a, array $b): int => $a[4] <=> $b[4]);

        return ['about' => $exam->name, 'columns' => [['নাম'], ['বিষয়'], ['পেয়েছে', 'num'], ['পূর্ণমান', 'num'], ['শতাংশ', 'percent'], ['বাড়তি যত্ন']], 'rows' => $rows];
    }

    /** All batches or sections of an exam, or a whole series of tests, in one list. */
    private function merit(array $q): array
    {
        $exam = Exam::need($q['exam'] ?? null);
        $series = $exam->data['series'] ?? null;
        $exams = $series ? Exam::where('data->series', $series)->pluck('id') : collect([$exam->id]);
        $rows = Result::with('student')->whereIn('exam_id', $exams)->get()->groupBy('student_id')->map(fn (Collection $c): array => [$c[0]->student->name, $c[0]->student->code, $c->count(), round($c->sum('total'), 2), $c->sum('full'), $c->sum('full') > 0 ? round($c->sum('total') / $c->sum('full') * 100, 1) : 0])->sortByDesc(5)->values();
        [$place, $last] = [0, null];

        return ['about' => $series ?? $exam->name, 'columns' => [['ক্রম', 'int'], ['নাম'], ['আইডি'], ['পরীক্ষা', 'int'], ['মোট', 'num'], ['পূর্ণমান', 'num'], ['শতাংশ', 'percent']], 'rows' => $rows->map(function (array $r, int $n) use (&$place, &$last): array {
            $r[5] === $last || $place = $n + 1;
            $last = $r[5];

            return [$place, ...$r];
        })->all()];
    }

    private function admit(array $q): array
    {
        $exam = Exam::need($q['exam'] ?? null);
        $need = (float) ($exam->data['attendance'] ?? Tenant::institute()->setting('present_needed'));
        $from = $exam->data['from'] ?? today()->startOfYear()->format('Y-m-d');

        return ['about' => $exam->name, 'columns' => [['দল'], ['রোল', 'int'], ['নাম'], ['উপস্থিতি', 'percent'], ['প্রবেশপত্র']], 'rows' => Enrolment::with('student', 'group')->whereIn('group_id', Group::whereIn('uuid', isset($q['group']) ? [$q['group']] : $exam->data['groups'])->select('id'))->where('state', 'active')->orderBy('group_id')->orderBy('roll')->get()->map(function (Enrolment $e) use ($need, $from): array {
            $p = Billing::presence($e, $from, today()->format('Y-m-d'));
            $percent = $p['days'] ? round($p['there'] / $p['days'] * 100) : 100;

            return [self::called($e->group), $e->roll, $e->student->name, $percent, $percent >= $need ? 'পাবে' : 'উপস্থিতি কম, প্রধান ঠিক করবেন', $e->uuid];
        })->all()];
    }

    private function board(array $q): array
    {
        return ['columns' => [['নাম'], ['পরীক্ষা'], ['রেজিস্ট্রেশন'], ['রোল'], ['বিষয়'], ['ফরম পূরণ'], ['ফি', 'money']], 'rows' => Record::where('kind', 'boardform')->where('is_active', true)->latest('id')->get()->map(fn (Record $r): array => [Student::find($r->student_id)?->name, $r->data['exam'], $r->data['reg'] ?? '', $r->data['roll'] ?? '', $r->data['subjects'] ?? '', ($r->data['done'] ?? false) ? 'হয়েছে' : 'বাকি', (int) ($r->data['fee'] ?? 0)])->all()];
    }

    private function hifz(array $q): array
    {
        $g = self::group($q['group'] ?? null);
        $ids = $g ? [$g->id] : (Reach::groups() ?? Group::where('kind', 'hifz')->pluck('id')->all());
        $on = Enrolment::with('student', 'group')->whereIn('group_id', $ids)->where('state', 'active')->get()->filter(fn (Enrolment $e): bool => $e->group->kind === 'hifz');
        $all = Recite::whereIn('student_id', $on->pluck('student_id'))->where('kind', '!=', 'gone')->orderBy('day')->orderBy('id')->get()->groupBy('student_id');

        return ['about' => self::called($g), 'columns' => [['নাম'], ['দল'], ['মুখস্থ পৃষ্ঠা', 'int'], ['পুরো পারা', 'int'], ['অনেক দিন শোনানো হয়নি'], ['আনুমানিক শেষ']], 'rows' => $on->map(function (Enrolment $e) use ($all): array {
            $m = Hifz::map($e->student, $all[$e->student_id] ?? collect());

            return [$e->student->name, self::called($e->group), $m['done'], collect($m['paras'])->filter(fn (array $p): bool => $p['have'] >= $p['pages'])->count(), Money::digits(collect($m['paras'])->where('old', true)->pluck('para')->implode(', ')), $m['end'] ? Billing::monthName($m['end']) : ''];
        })->values()->all(), 'note' => 'শেষ হওয়ার সময় গত ৯০ দিনের গতি ধরে শুধু অনুমান।'];
    }

    // ------------------------------------------------------------------ staff

    private function staff(array $q): array
    {
        $days = StaffDay::whereBetween('day', [$q['from'], $q['to']])->get()->groupBy('member_id');

        return ['about' => self::span($q), 'columns' => [['নাম'], ['উপস্থিত', 'int'], ['দেরি', 'int'], ['ছুটি', 'int'], ['অনুপস্থিত', 'int']], 'rows' => Member::whereIn('role', Member::STAFF)->where('is_active', true)->get()->map(function (Member $m) use ($days): array {
            $d = ($days[$m->id] ?? collect())->countBy('state');

            return [$m->name, $d['P'] ?? 0, $d['L'] ?? 0, $d['E'] ?? 0, $d['A'] ?? 0];
        })->all()];
    }

    /** Whether registers, lessons and marks were written in time. */
    private function timely(array $q): array
    {
        $sheets = Sheet::where('slot', '')->whereBetween('day', [$q['from'], $q['to']])->get()->groupBy('member_id');
        $lessons = Lesson::whereBetween('day', [$q['from'], $q['to']])->get()->groupBy('member_id');
        $left = Paper::with('subject', 'exam')->get()->filter(fn (Paper $p): bool => $p->exam->state === 'marking' && ! $p->marks);

        return ['about' => self::span($q), 'columns' => [['শিক্ষক'], ['হাজিরা দিয়েছেন', 'int'], ['একই দিনে', 'int'], ['ক্লাসের লেখা', 'int'], ['নম্বর বাকি (বিষয়)', 'int']], 'rows' => Member::whereIn('role', ['teacher', 'head'])->where('is_active', true)->get()->map(fn (Member $m): array => [$m->name, ($sheets[$m->id] ?? collect())->count(), ($sheets[$m->id] ?? collect())->filter(fn (Sheet $s): bool => $s->created_at->format('Y-m-d') === $s->day->format('Y-m-d'))->count(), ($lessons[$m->id] ?? collect())->count(), $left->filter(fn (Paper $p): bool => $p->subject?->teacher_id === $m->id)->count()])->all()];
    }

    private function wages(array $q): array
    {
        return ['about' => Billing::monthName($q['month']), 'columns' => [['নাম'], ['মোট', 'money'], ['অগ্রিম কাটা', 'money'], ['হাতে পাবেন', 'money'], ['অবস্থা']], 'rows' => Record::where('kind', 'payslip')->where('is_active', true)->where('day', $q['month'].'-01')->get()->map(fn (Record $r): array => [Member::byUuid($r->data['member'])?->name, (int) $r->data['net'] + (int) $r->data['advance'], (int) $r->data['advance'], (int) $r->data['net'], $r->state === 'paid' ? 'পরিশোধিত' : 'বাকি'])->all()];
    }

    // ------------------------------------------------------------------ coaching

    /** What a batch really leaves: what came in, less the teacher, sheets, the room and advertising. */
    private function profit(array $q): array
    {
        $rooms = Record::where('kind', 'room')->get()->keyBy('uuid');
        $goods = Record::where('kind', 'good')->get()->keyBy('uuid');
        $ads = Record::where('kind', 'adspend')->where('is_active', true)->whereNotNull('group_id')->get()->filter(fn (Record $r): bool => $r->data['month'] >= substr($q['from'], 0, 7) && $r->data['month'] <= substr($q['to'], 0, 7))->groupBy('group_id');
        $rows = [];
        foreach (Group::where('kind', 'batch')->when(Tenant::seen(), fn ($x, $b) => $x->where('branch_id', $b))->orderBy('state')->orderBy('name')->get() as $g) {
            $in = (int) Entry::where('group_id', $g->id)->where('kind', 'fee')->whereBetween('day', [$q['from'], $q['to']])->sum('amount');
            $teacher = (int) Share::where('group_id', $g->id)->where('kind', '!=', 'paid')->whereBetween('period', [substr($q['from'], 0, 7), substr($q['to'], 0, 7)])->sum('amount');
            $lessons = Lesson::where('group_id', $g->id)->whereIn('state', ['done', 'makeup'])->whereBetween('day', [$q['from'], $q['to']])->count();
            $room = $lessons * (int) ($rooms[$g->room]->data['cost'] ?? 0);
            $sheets = (int) Record::where('kind', 'handout')->where('group_id', $g->id)->where('is_active', true)->whereBetween('day', [$q['from'], $q['to']])->get()->sum(fn (Record $h): float => count($h->data['got'] ?? []) * self::cost($h->data['good'], $goods));
            $ad = (int) ($ads[$g->id] ?? collect())->sum(fn (Record $r): int => (int) $r->data['amount']);
            $spent = -(int) Entry::where('group_id', $g->id)->where('kind', 'spend')->whereBetween('day', [$q['from'], $q['to']])->sum('amount');
            $n = Enrolment::where('group_id', $g->id)->where('state', 'active')->count();
            if ($in === 0 && $teacher === 0 && $n === 0) {
                continue;
            }
            // Each student leaves what is left after a share in percent; that has to carry what is the same for one and for forty.
            $percent = Shares::contracts($g, $q['to'], 'আয়ের শতাংশ')->sum(fn (Record $c): float => (float) $c->data['rate']) / 100;
            $flat = $room + $ad + $spent + (int) Share::where('group_id', $g->id)->whereIn('kind', ['class', 'monthly'])->whereBetween('period', [substr($q['from'], 0, 7), substr($q['to'], 0, 7)])->sum('amount');
            $each = $n > 0 ? $in / $n * (1 - $percent) - $sheets / $n : 0;
            $rows[] = [$g->name, $n, $in, $teacher, $sheets, $room, $ad + $spent, $in - $teacher - $sheets - $room - $ad - $spent, $each > 0 ? (int) ceil($flat / $each) : null, $g->uuid];
        }

        return ['about' => self::span($q), 'columns' => [['ব্যাচ'], ['শিক্ষার্থী', 'int'], ['আয়', 'money'], ['শিক্ষক', 'money'], ['শিট', 'money'], ['কক্ষ', 'money'], ['বিজ্ঞাপন ও অন্য', 'money'], ['লাভ', 'money'], ['কতজনে খরচ ওঠে', 'int']], 'rows' => $rows];
    }

    /** @param Collection<string, Record> $goods */
    private static function cost(string $good, Collection $goods): float
    {
        $b = Move::where('good', $good)->where('kind', 'buy')->where('qty', '>', 0)->selectRaw('sum(qty * price) as cost, sum(qty) as qty')->first();

        return $b && $b->qty > 0 ? $b->cost / $b->qty : 0;
    }

    private function shares(array $q): array
    {
        $all = Share::where('period', '<=', $q['month'])->get()->groupBy('member_id');
        $m = Member::whereIn('id', $all->keys())->get()->keyBy('id');

        return ['about' => Billing::monthName($q['month']), 'columns' => [['শিক্ষক'], ['এই মাসের আয়', 'money'], ['এই মাসে দেওয়া', 'money'], ['মোট পাওনা', 'money']], 'rows' => $all->map(fn (Collection $s, int $id): array => [$m[$id]->name, (int) $s->where('period', $q['month'])->where('kind', '!=', 'paid')->sum('amount'), -(int) $s->where('period', $q['month'])->where('kind', 'paid')->sum('amount'), (int) $s->sum('amount'), $m[$id]->uuid])->values()->all()];
    }

    private function sources(array $q): array
    {
        $leads = Record::where('kind', 'lead')->whereBetween('created_at', [$q['from'], $q['to'].' 23:59:59'])->get()->groupBy(fn (Record $r): string => $r->data['source']);
        $ads = Record::where('kind', 'adspend')->where('is_active', true)->get()->filter(fn (Record $r): bool => $r->data['month'] >= substr($q['from'], 0, 7) && $r->data['month'] <= substr($q['to'], 0, 7))->groupBy(fn (Record $r): string => $r->data['source'])->map(fn ($c): int => (int) $c->sum(fn (Record $r): int => (int) $r->data['amount']));

        return ['about' => self::span($q), 'columns' => [['উৎস'], ['খোঁজ', 'int'], ['ভর্তি', 'int'], ['হার', 'percent'], ['খরচ', 'money'], ['ভর্তি প্রতি খরচ', 'money']], 'rows' => $leads->keys()->merge($ads->keys())->unique()->map(function (string $s) use ($leads, $ads): array {
            [$all, $in, $cost] = [($leads[$s] ?? collect())->count(), ($leads[$s] ?? collect())->where('state', 'in')->count(), $ads[$s] ?? 0];

            return [$s, $all, $in, $all ? round($in / $all * 100) : 0, $cost, $in ? (int) round($cost / $in) : 0];
        })->sortByDesc(2)->values()->all(), 'sum' => null];
    }

    private function seats(array $q): array
    {
        return ['columns' => [['ব্যাচ'], ['ভর্তি', 'int'], ['আসন', 'int'], ['ফাঁকা', 'int'], ['ভরা', 'percent'], ['অপেক্ষায়', 'int']], 'rows' => Group::where('kind', 'batch')->where('state', 'active')->get()->map(function (Group $g): array {
            $n = Enrolment::where('group_id', $g->id)->whereIn('state', ['active', 'paused'])->count();

            return [$g->name, $n, $g->seats, $g->seats ? $g->seats - $n : null, $g->seats ? round($n / $g->seats * 100) : null, Enrolment::where('group_id', $g->id)->where('state', 'waiting')->count()];
        })->sortBy(4)->values()->all()];
    }

    // ------------------------------------------------------------------ store, kitchen, campuses

    private function meals(array $q): array
    {
        $first = CarbonImmutable::parse($q['month'].'-01');
        $last = min($first->endOfMonth()->startOfDay(), CarbonImmutable::today());
        $r = Kitchen::rate($first, $last);
        $rows = [];
        for ($d = $first; $d->lte($last); $d = $d->addDay()) {
            $day = Kitchen::day($d->format('Y-m-d'));
            $rows[] = [$d->format('Y-m-d'), ...array_map(fn (array $m): int => $m['students'] + $m['guests'], array_values($day)), -(int) Entry::where('head', 'বাজার ও রান্না')->where('day', $d->format('Y-m-d'))->sum('amount')];
        }

        return ['about' => Billing::monthName($q['month']), 'columns' => [['তারিখ', 'date'], ...array_map(fn (string $m): array => [$m, 'int'], array_values((array) Tenant::institute()->setting('meals'))), ['বাজার', 'money']], 'rows' => $rows, 'note' => 'মিল রেট '.Money::taka($r['rate']).' (খরচ '.Money::taka($r['spent']).', মিল '.Money::digits((string) $r['meals']).')'];
    }

    private function stock(array $q): array
    {
        $have = Move::selectRaw('good, sum(qty) as qty')->groupBy('good')->pluck('qty', 'good');
        $goods = Record::where('kind', 'good')->where('is_active', true)->get();

        return ['columns' => [['জিনিস'], ['ধরন'], ['আছে', 'num'], ['একক'], ['বিক্রির দাম', 'money'], ['অবস্থা']], 'rows' => $goods->map(fn (Record $g): array => [$g->data['name'], $g->data['type'], (float) ($have[$g->uuid] ?? 0), $g->data['unit'], (int) ($g->data['price'] ?? 0), isset($g->data['low']) && ($have[$g->uuid] ?? 0) <= $g->data['low'] ? 'কমে গেছে' : ''])->all(), 'sum' => null];
    }

    private function sales(array $q): array
    {
        $goods = Record::where('kind', 'good')->get()->keyBy('uuid');

        return ['about' => self::span($q), 'columns' => [['জিনিস'], ['বিক্রি', 'num'], ['টাকা', 'money'], ['কেনা দাম', 'money'], ['লাভ', 'money']], 'rows' => Move::whereIn('kind', ['sell', 'back'])->whereBetween('day', [$q['from'], $q['to']])->where(fn ($x) => $x->where('kind', 'sell')->orWhere('note', 'like', 'receipt:%'))->get()->groupBy('good')->map(function (Collection $m, string $u) use ($goods): array {
            [$n, $got] = [-(float) $m->sum('qty'), (int) round(-$m->sum(fn (Move $x): float => $x->qty * $x->price))];
            $cost = (int) round($n * self::cost($u, $goods));

            return [$goods[$u]->data['name'] ?? '', $n, $got, $cost, $got - $cost];
        })->values()->all()];
    }

    private function branches(array $q): array
    {
        return ['about' => self::span($q), 'columns' => [['শাখা'], ['শিক্ষার্থী', 'int'], ['স্টাফ', 'int'], ['আয়', 'money'], ['ব্যয়', 'money'], ['বাকি', 'money']], 'rows' => Branch::where('is_active', true)->get()->map(function (Branch $b) use ($q): array {
            $e = Entry::where('branch_id', $b->id)->whereBetween('day', [$q['from'], $q['to']])->whereIn('kind', self::REAL)->selectRaw('kind, sum(amount) as amount')->groupBy('kind')->pluck('amount', 'kind');
            $out = collect(['spend', 'wage', 'share', 'advance'])->sum(fn (string $k): int => (int) ($e[$k] ?? 0));

            return [$b->name, Student::where('branch_id', $b->id)->where('state', 'active')->count(), Member::whereIn('role', Member::STAFF)->where('branch_id', $b->id)->where('is_active', true)->count(), (int) $e->sum() - $out, -$out, Book::owing()->only(Student::where('branch_id', $b->id)->pluck('id')->all())->sum()];
        })->all()];
    }

    // ------------------------------------------------------------------ pages of their own

    /** The page of the committee: the month on one sheet of paper. @return array<string, mixed> */
    public function committee(string $month): array
    {
        $first = CarbonImmutable::parse("$month-01");
        $q = ['from' => $first->format('Y-m-d'), 'to' => $first->endOfMonth()->format('Y-m-d'), 'month' => $month, 'year' => (int) $first->format('Y')];
        $in = $this->incomes($q);
        $accounts = Entry::where('day', '<=', $q['to'])->selectRaw('account, sum(amount) as amount')->groupBy('account')->get()->filter(fn ($r): bool => (int) $r->amount !== 0)->map(fn ($r): array => ['name' => self::accountName($r->account), 'amount' => (int) $r->amount])->values();

        return ['month' => $month, 'name' => Billing::monthName($month), 'in' => collect($in['rows'])->where(0, 'আয়')->map(fn (array $r): array => ['name' => $r[1], 'amount' => $r[2]])->values(), 'out' => collect($in['rows'])->where(0, 'ব্যয়')->map(fn (array $r): array => ['name' => $r[1], 'amount' => $r[3]])->values(),
            'before' => (int) Entry::where('day', '<', $q['from'])->whereNot('kind', 'pocket')->sum('amount'), 'accounts' => $accounts, 'pocket' => (int) Entry::where('kind', 'pocket')->where('day', '<=', $q['to'])->sum('amount'), 'due' => (int) Book::owing($q['to'])->sum(), 'due_people' => Book::owing($q['to'])->count(),
            'funds' => Modules::has('funds') ? collect($this->funds($q)['rows'])->map(fn (array $r): array => ['name' => $r[0], 'before' => $r[1], 'in' => $r[2], 'out' => $r[3], 'left' => $r[4]])->all() : [],
            'students' => Student::where('state', 'active')->count(), 'new' => Enrolment::whereBetween('joined_on', [$q['from'], $q['to']])->distinct()->count('student_id'), 'left' => Enrolment::where('state', 'left')->whereBetween('left_on', [$q['from'], $q['to']])->distinct()->count('student_id'), 'staff' => Member::whereIn('role', Member::STAFF)->where('is_active', true)->count()];
    }

    /** What the head should know in the morning. @return array<string, mixed> */
    public function morning(): array
    {
        $today = today()->format('Y-m-d');
        $branch = Tenant::seen();
        $groups = Group::where('state', 'active')->whereIn('kind', ['class', 'jamat', 'hifz', 'batch'])->when($branch, fn ($q) => $q->where('branch_id', $branch))->orderBy('sort')->orderBy('id')->get();
        $sheets = Sheet::where('day', $today)->where('slot', '')->get()->keyBy('group_id');
        $on = Enrolment::with('student.family')->whereIn('group_id', $groups->modelKeys())->where('state', 'active')->get()->groupBy('group_id');
        $strips = [];
        $away = [];
        foreach ($groups as $g) {
            $all = $on[$g->id] ?? collect();
            $s = $sheets[$g->id] ?? null;
            $by = collect($s?->marks)->only($all->pluck('uuid')->all());
            $strips[] = ['group' => $g->uuid, 'name' => self::called($g), 'all' => $all->count(), 'marked' => $s !== null, 'there' => $by->filter(fn (array $m): bool => in_array($m[0], ['P', 'L', 'G'], true))->count(), 'late' => $by->where(0, 'L')->count(), 'away' => $by->where(0, 'A')->count(), 'leave' => $by->where(0, 'E')->count()];
            foreach ($all as $e) {
                ($by[$e->uuid][0] ?? null) === 'A' && $away[] = ['student' => $e->student->uuid, 'name' => $e->student->name, 'group' => self::called($g), 'phone' => $e->student->family?->phone, 'why' => $by[$e->uuid][2] ?? null];
            }
        }
        $staff = StaffDay::where('day', $today)->get()->keyBy('member_id');
        $gone = Member::whereIn('role', Member::STAFF)->where('is_active', true)->get()->filter(fn (Member $m): bool => in_array($staff[$m->id]->state ?? null, ['A', 'E'], true));
        $receipts = Receipt::where('day', $today)->whereIn('kind', ['fee', 'donation', 'sale'])->when($branch, fn ($q) => $q->where('branch_id', $branch));

        return ['day' => $today, 'groups' => $strips, 'away' => $away, 'staff_away' => $gone->map(fn (Member $m): array => ['uuid' => $m->uuid, 'name' => $m->name, 'state' => $staff[$m->id]->state, 'slots' => $this->slots($m)])->values()->all(),
            'taken' => (int) $receipts->sum('total'), 'due' => (int) Book::owing()->sum(), 'owing' => Book::owing()->count(), 'approvals' => Approval::where('state', 'waiting')->count(), 'permits' => $this->permits(), 'low' => $this->low()];
    }

    /** Classes of today that have no teacher, with whoever is free. @return list<array<string, mixed>> */
    public function slots(Member $away): array
    {
        $day = (string) today()->dayOfWeek;
        $all = Record::where('kind', 'slot')->where('is_active', true)->get()->filter(fn (Record $r): bool => (string) $r->data['weekday'] === $day);
        $covers = Record::where('kind', 'cover')->where('is_active', true)->where('day', today())->get()->keyBy(fn (Record $r): string => $r->data['slot']);
        $out = StaffDay::where('day', today())->whereIn('state', ['A', 'E'])->pluck('member_id');
        $teachers = Member::whereIn('role', ['teacher', 'head'])->where('is_active', true)->whereNotIn('id', $out)->get();

        return $all->filter(fn (Record $r): bool => ($r->data['member'] ?? null) === $away->uuid)->sortBy(fn (Record $r): string => $r->data['from'])->map(function (Record $r) use ($all, $teachers, $covers): array {
            $busy = $all->filter(fn (Record $o): bool => $o->data['from'] < $r->data['to'] && $o->data['to'] > $r->data['from'])->map(fn (Record $o) => $o->data['member'] ?? null)->merge($covers->filter(fn (Record $c): bool => ($s = $all->firstWhere('uuid', $c->data['slot'])) && $s->data['from'] < $r->data['to'] && $s->data['to'] > $r->data['from'])->map(fn (Record $c): string => $c->data['member']))->filter()->all();

            return ['slot' => $r->uuid, 'group' => self::called(Group::find($r->group_id)), 'subject' => $r->data['subject'] ?? '', 'from' => $r->data['from'], 'to' => $r->data['to'], 'cover' => isset($covers[$r->uuid]) ? Member::byUuid($covers[$r->uuid]->data['member'])?->name : null, 'free' => $teachers->reject(fn (Member $m): bool => in_array($m->uuid, $busy, true))->map(fn (Member $m): array => ['uuid' => $m->uuid, 'name' => $m->name])->values()->all()];
        })->values()->all();
    }

    /** Papers of the institute that end soon. @return list<array<string, mixed>> */
    public function permits(): array
    {
        return Record::where('kind', 'permit')->where('is_active', true)->get()->filter(fn (Record $r): bool => CarbonImmutable::parse($r->data['ends'])->subDays((int) $r->data['before'])->isPast())->map(fn (Record $r): array => ['name' => $r->data['name'], 'ends' => $r->data['ends']])->values()->all();
    }

    /** @return list<string> */
    private function low(): array
    {
        return Modules::has('store') ? collect($this->stock([])['rows'])->filter(fn (array $r): bool => $r[5] !== '')->pluck(0)->all() : [];
    }
}
