<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Charge;
use App\Models\Entry;
use App\Models\Member;
use App\Models\Record;
use App\Support\Defaults;
use App\Support\Tenant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The book of money. Everything in it only grows; what is due or in an account is always counted from the rows. */
class Book
{
    /** What is still to be paid for these charges. @param list<int>|null $ids @return Collection<int, int> charge id => paisa */
    public static function dues(?array $ids = null, ?int $student = null): Collection
    {
        return DB::table('charges as c')->where('c.institute_id', Tenant::id())->when($ids !== null, fn ($q) => $q->whereIn('c.id', $ids))->when($student, fn ($q) => $q->where('c.student_id', $student))
            ->selectRaw('c.id, c.amount - c.discount + (select coalesce(sum(x.amount), 0) from changes x where x.charge_id = c.id) - (select coalesce(sum(p.amount), 0) from pays p where p.charge_id = c.id) as due')->pluck('due', 'id')->map(fn ($n): int => (int) $n);
    }

    /** Bills that are not settled. */
    public static function open(): Builder
    {
        return DB::table('charges as o')->where('o.institute_id', Tenant::id())->whereRaw('o.amount - o.discount + (select coalesce(sum(x.amount), 0) from changes x where x.charge_id = o.id) - (select coalesce(sum(p.amount), 0) from pays p where p.charge_id = o.id) <> 0')->select('o.id');
    }

    public static function due(Charge $c): int
    {
        return self::dues([$c->id])[$c->id];
    }

    /** Who owes something that is due by now. @return Collection<int, int> student id => paisa */
    public static function owing(?string $day = null): Collection
    {
        $day ??= today()->format('Y-m-d');

        return collect(DB::select('select student_id, sum(due) as due from (select c.student_id, c.amount - c.discount + (select coalesce(sum(x.amount), 0) from changes x where x.charge_id = c.id) - (select coalesce(sum(p.amount), 0) from pays p where p.charge_id = c.id) as due from charges c where c.institute_id = ? and c.due_on <= ?) t group by student_id having sum(due) > 0', [Tenant::id(), $day]))
            ->mapWithKeys(fn ($r): array => [(int) $r->student_id => (int) $r->due]);
    }

    /** Paid before there was a bill for it. */
    public static function advance(int $student): int
    {
        return (int) DB::table('pays')->where('institute_id', Tenant::id())->where('student_id', $student)->whereNull('charge_id')->sum('amount');
    }

    public static function balance(string $account, ?string $fund = null): int
    {
        return (int) DB::table('entries')->where('institute_id', Tenant::id())->where('account', $account)->when($fund, fn ($q) => $q->where('fund', $fund))->sum('amount');
    }

    public static function fund(string $fund): int
    {
        return (int) DB::table('entries')->where('institute_id', Tenant::id())->where('fund', $fund)->sum('amount');
    }

    /** Cash somebody took is in their hand until they hand it over; the owner and the head keep the cash box themselves. */
    public static function into(string $account, ?Member $m): string
    {
        return $account === 'cash' && $m !== null && ! $m->hasRole('owner', 'head') ? "hand:$m->uuid" : $account;
    }

    public static function account(string $account): string
    {
        $banks = array_map(fn (array $b): string => 'bank:'.$b['id'], (array) Tenant::institute()->setting('banks'));
        isset(Defaults::ACCOUNTS[$account]) || in_array($account, $banks, true) || (str_starts_with($account, 'hand:') && Member::byUuid(substr($account, 5))) || throw new Refused('ACCOUNT', 'হিসাবটি পাওয়া যায়নি।', 'There is no such account.');

        return $account;
    }

    /** The rule of a fund: what it may pay for, and that it never gives what it does not have. */
    public static function mayPay(string $fund, string $head, int $amount): void
    {
        if ($fund === 'general') {
            return;
        }
        $f = Record::where('kind', 'fund')->where('uuid', $fund)->first() ?? throw new Refused('FUND', 'ফান্ডটি পাওয়া যায়নি।', 'There is no such fund.');
        $heads = array_filter(array_map(trim(...), preg_split('/[,\n]+/u', (string) ($f->data['heads'] ?? ''))));
        if ($heads && ! in_array($head, $heads, true)) {
            throw new Refused('FUND_HEAD', "\"{$f->data['name']}\" ফান্ড থেকে \"$head\" খাতে খরচ করা যায় না। প্রতিষ্ঠানের ঠিক করা খাত: ".implode(', ', $heads).'।', "The fund \"{$f->data['name']}\" may not pay for \"$head\".");
        }
        if (self::fund($fund) < $amount) {
            throw new Refused('FUND_EMPTY', "\"{$f->data['name']}\" ফান্ডে এত টাকা নেই। আছে ".Notify::money(self::fund($fund)).'।', 'There is not that much in this fund.');
        }
    }

    public static function fundId(?string $fund): string
    {
        return in_array($fund, [null, '', 'general'], true) ? 'general' : Record::where('kind', 'fund')->where('uuid', $fund)->firstOrFail()->uuid;
    }

    /** @param array<string, mixed> $row */
    public static function write(array $row): Entry
    {
        return Entry::create($row + ['branch_id' => Tenant::branch()->id, 'day' => today()->format('Y-m-d'), 'fund' => 'general', 'member_id' => Tenant::member()?->id]);
    }
}
