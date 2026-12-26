<?php

namespace App\Services;

use App\Models\Change;
use App\Models\Charge;
use App\Models\Enrolment;
use App\Models\Entry;
use App\Models\Group;
use App\Models\Lesson;
use App\Models\Pay;
use App\Models\Record;
use App\Models\Sheet;
use App\Support\Defaults;
use App\Support\Modules;
use App\Support\Tenant;
use Carbon\CarbonImmutable;

/** Writes bills. A bill keeps the price of its day: what changes later in the fees never touches a bill that is written. */
class Billing
{
    private const MONTHS = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];

    public static function monthName(string $month): string
    {
        return self::MONTHS[(int) substr($month, 5, 2) - 1].' '.\App\Support\Money::digits(substr($month, 0, 4));
    }

    public static function head(string $head): string
    {
        return ((array) Tenant::institute()->setting('fee_heads'))[$head] ?? Defaults::FEE_HEADS[$head] ?? $head;
    }

    /** One bill, once. Answers null when it is there already. @param array<string, mixed> $data */
    public static function charge(Enrolment $e, string $head, string $period, string $label, int $amount, string $due, array $data = [], ?int $discount = null): ?Charge
    {
        if ($amount <= 0 || Charge::where(['enrolment_id' => $e->id, 'head' => $head, 'period' => $period])->exists()) {
            return null;
        }
        $discount ??= self::discount($e, $head, $amount, $due, $data);
        $c = Charge::create(['student_id' => $e->student_id, 'enrolment_id' => $e->id, 'group_id' => $e->group_id, 'head' => $head, 'period' => $period, 'label' => $label, 'amount' => $amount, 'discount' => $discount, 'due_on' => $due, 'data' => $data ?: null, 'member_id' => Tenant::member()?->id]);
        Shares::billed($c, $amount - $discount, $c->uuid);
        self::useAdvance($c);

        return $c;
    }

    /** What was promised to this student: percent or taka, for one head or all, between two days. @param array<string, mixed> $why */
    private static function discount(Enrolment $e, string $head, int $amount, string $due, array &$why): int
    {
        $sum = 0;
        foreach ($e->fee['discounts'] ?? [] as $d) {
            if (in_array($d['head'] ?? '*', ['*', $head], true) && ($d['from'] ?? $due) <= $due && ($d['to'] ?? $due) >= $due) {
                $off = $d['kind'] === 'percent' ? (int) round($amount * $d['value'] / 100) : (int) $d['value'];
                $sum += $off;
                $why['why'][] = ['reason' => $d['reason'], 'amount' => $off];
            }
        }

        return min($amount, $sum);
    }

    /** Money that was paid ahead goes to the new bill. The cash was in the account already, so only its head changes. */
    public static function useAdvance(Charge $c): void
    {
        foreach (Pay::where('student_id', $c->student_id)->whereNull('charge_id')->selectRaw('receipt_id, sum(amount) as left_over')->groupBy('receipt_id')->havingRaw('sum(amount) > 0')->get() as $a) {
            $use = min((int) $a->left_over, Book::due($c));
            if ($use <= 0) {
                return;
            }
            Pay::create(['receipt_id' => $a->receipt_id, 'student_id' => $c->student_id, 'amount' => -$use]);
            $p = Pay::create(['receipt_id' => $a->receipt_id, 'charge_id' => $c->id, 'student_id' => $c->student_id, 'amount' => $use]);
            $from = Entry::where('receipt_id', $a->receipt_id)->where('amount', '>', 0)->first();
            foreach ([['advance', -$use, null], [$c->head, $use, $c->group_id]] as [$head, $n, $group]) {
                Book::write(['account' => $from?->account ?? 'cash', 'head' => $head, 'kind' => 'fee', 'amount' => $n, 'group_id' => $group, 'receipt_id' => $a->receipt_id, 'note' => 'অগ্রিম থেকে']);
            }
            Shares::paid($p, $c);
        }
    }

    /** The bills of a month for one group. @return array{made: int, there: int} */
    public static function month(Group $g, string $month): array
    {
        [$first, $last] = [CarbonImmutable::parse("$month-01"), CarbonImmutable::parse("$month-01")->endOfMonth()->startOfDay()];
        $day = min((int) Tenant::institute()->setting('due_day'), $last->day);
        $made = $there = 0;
        foreach (Enrolment::where('group_id', $g->id)->whereIn('state', ['active', 'paused'])->where('joined_on', '<=', $last->format('Y-m-d'))->get() as $e) {
            $by = $e->fee['by'] ?? Tenant::institute()->setting('month_by');
            $due = $by === 'joined' ? $first->setDay(min($e->joined_on->day, $last->day)) : $first->setDay($day);
            $part = self::part($e, $first, $last, $by);
            foreach (self::lines($g, $e, $month, $first, $last) as $head => [$amount, $data]) {
                $n = $head === 'class' ? $amount : (int) (round($amount * $part / 100) * 100);
                if ($n <= 0) {
                    continue;
                }
                $label = self::head($head).', '.self::monthName($month).($part < 1 && $head !== 'class' ? ' (আংশিক)' : '');
                self::charge($e, $head, $month, $label, $n, $due->format('Y-m-d'), $data + ($part < 1 ? ['part' => round($part, 3), 'whole' => $amount] : [])) ? $made++ : $there++;
            }
        }

        return ['made' => $made, 'there' => $there];
    }

    /** What part of the month counts: from the day somebody joined, without the days of a break. */
    private static function part(Enrolment $e, CarbonImmutable $first, CarbonImmutable $last, string $by): float
    {
        $days = 0;
        $start = $by === 'calendar' && ($e->fee['prorate'] ?? Tenant::institute()->hasFamily('coaching')) && $e->joined_on->gt($first) ? CarbonImmutable::parse($e->joined_on) : $first;
        $off = [...($e->data['pauses'] ?? []), ...Record::where('kind', 'closure')->where('data->how', 'less')->get()->pluck('data')->all()];
        for ($d = $start; $d->lte($last); $d = $d->addDay()) {
            $free = collect($off)->contains(fn (array $p): bool => $p['from'] <= $d->format('Y-m-d') && ($p['to'] ?? '9999') >= $d->format('Y-m-d'));
            $days += $free ? 0 : 1;
        }

        return $days / $last->day;
    }

    /** @return array<string, array{0: int, 1: array<string, mixed>}> head => amount and what the bill should remember */
    private static function lines(Group $g, Enrolment $e, string $month, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $lines = [];
        $type = $e->fee['type'] ?? $g->data['fee_type'] ?? 'month';
        if ($type === 'month') {
            foreach ($g->fees ?? [] as $f) {
                ($f['every'] ?? 'month') === 'month' && $lines[$f['head']] = [(int) ($e->fee['amounts'][$f['head']] ?? $f['amount']), []];
            }
            // A head only this student has, such as food or a bed.
            foreach ($e->fee['amounts'] ?? [] as $head => $amount) {
                $lines[$head] ??= collect($g->fees ?? [])->contains('head', $head) ? [0, []] : [(int) $amount, []];
            }
        } elseif ($type === 'class') {
            $n = Lesson::where('group_id', $g->id)->whereIn('state', ['done', 'makeup'])->whereBetween('day', [max($first->format('Y-m-d'), $e->joined_on->format('Y-m-d')), $last->format('Y-m-d')])->count();
            $lines['class'] = [$n * (int) ($e->fee['amounts']['class'] ?? collect($g->fees)->firstWhere('head', 'class')['amount'] ?? 0), ['classes' => $n]];
        }
        if (Modules::has('transport')) {
            foreach (Record::where('kind', 'rider')->where('student_id', $e->student_id)->where('is_active', true)->where('day', '<=', $last->format('Y-m-d'))->get() as $r) {
                self::firstOf($e) && $lines['transport'] = [(int) $r->data['fare'], ['route' => $r->data['route']]];
            }
        }
        if (Modules::has('hostel') && ($rate = (int) Tenant::institute()->setting('meal_rate')) > 0 && self::firstOf($e) && Record::where('kind', 'bed')->where('student_id', $e->student_id)->where('is_active', true)->exists() && ! isset($lines['food'])) {
            $meals = Kitchen::eaten($e->student_id, $first, min($last, CarbonImmutable::today()));
            $lines['food'] = [(int) round($meals * $rate), ['meals' => $meals, 'rate' => $rate]];
        }

        return $lines;
    }

    /** What belongs to the student and not to a course is billed with one of several enrolments only. */
    private static function firstOf(Enrolment $e): bool
    {
        return (int) Enrolment::where('student_id', $e->student_id)->whereIn('state', ['active', 'paused'])->min('id') === $e->id;
    }

    /** The bills that come with joining: what is paid once, and a course that is paid whole or in parts. */
    public static function joined(Enrolment $e, Group $g): void
    {
        $day = $e->joined_on->format('Y-m-d');
        $type = $e->fee['type'] ?? $g->data['fee_type'] ?? 'month';
        foreach ($g->fees ?? [] as $f) {
            if (($f['every'] ?? 'month') === 'once' && ! in_array($f['head'], $e->fee['skip'] ?? [], true)) {
                self::charge($e, $f['head'], 'once', self::head($f['head']).', '.$g->name, (int) ($e->fee['amounts'][$f['head']] ?? $f['amount']), $day);
            }
        }
        if (in_array($type, ['course', 'parts'], true)) {
            $all = (int) ($e->fee['amounts']['course'] ?? collect($g->fees ?? [])->firstWhere('head', 'course')['amount'] ?? 0);
            if ($type === 'course' || empty($e->fee['parts'])) {
                self::charge($e, 'course', 'course', self::head('course').', '.$g->name, $all, $day);

                return;
            }
            // The discount is taken from the whole price and spread over the parts, so no part is cut twice.
            $why = [];
            $off = self::discount($e, 'course', $all, $day, $why);
            $rest = $off;
            foreach (array_values($e->fee['parts']) as $n => $p) {
                $last = $n === count($e->fee['parts']) - 1;
                $cut = min((int) $p['amount'], $last ? $rest : (int) (round($off * $p['amount'] / max(1, $all) / 100) * 100));
                $rest -= $cut;
                self::charge($e, 'course', 'part-'.($n + 1), self::head('course').', '.$g->name.', কিস্তি '.\App\Support\Money::digits((string) ($n + 1)), (int) $p['amount'], $p['on'], $why, $cut);
            }
        }
    }

    /** Less to pay for a bill that is written: a waiver, a closed week, somebody who left. The bill itself stays as it was. */
    public static function change(Charge $c, int $amount, string $kind, string $reason, ?int $by = null): ?Change
    {
        $amount = $amount < 0 ? -min(-$amount, max(0, Book::due($c))) : $amount;
        if ($amount === 0) {
            return null;
        }
        $x = Change::create(['charge_id' => $c->id, 'amount' => $amount, 'kind' => $kind, 'reason' => mb_substr($reason, 0, 300), 'member_id' => Tenant::member()?->id, 'approved_by' => $by]);
        Shares::billed($c, $amount, $x->uuid);

        return $x;
    }

    /** A small fee for a late month, never above the limit the institute has set, and only once for a bill. Off from the start. */
    public static function late(): int
    {
        $i = Tenant::institute();
        [$fee, $most] = [(int) $i->setting('late_fee'), (int) $i->setting('late_most')];
        if ($fee <= 0) {
            return 0;
        }
        $made = 0;
        foreach (Charge::whereIn('head', ['monthly', 'class'])->where('due_on', '<', today())->where('due_on', '>', today()->subDays(60))->get() as $c) {
            if (Book::due($c) > 0 && ($e = Enrolment::find($c->enrolment_id))) {
                $made += self::charge($e, 'late', $c->period, self::head('late').', '.$c->label, $most > 0 ? min($fee, $most) : $fee, today()->format('Y-m-d'), [], 0) ? 1 : 0;
            }
        }

        return $made;
    }

    /** How often a student was there between two days. @return array{there: int, days: int} */
    public static function presence(Enrolment $e, string $from, string $to): array
    {
        $uuid = $e->uuid;
        $marks = Sheet::where('group_id', $e->group_id)->where('slot', '')->whereBetween('day', [$from, $to])->get()->map(fn (Sheet $s) => $s->marks[$uuid][0] ?? null)->filter();

        return ['there' => $marks->filter(fn (string $m): bool => in_array($m, ['P', 'L', 'E'], true))->count(), 'days' => $marks->count()];
    }
}
