<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Group;
use App\Models\Lesson;
use App\Models\Member;
use App\Models\Pay;
use App\Models\Record;
use App\Models\Share;
use App\Support\Modules;
use App\Support\Tenant;
use Illuminate\Support\Collection;

/** What a teacher earns. It is worked out with the agreement of that time and written down, so a new agreement never touches an old month. */
class Shares
{
    /** The agreements of a day for a group: a teacher's own one for the group goes before the general one. @return Collection<int, Record> */
    public static function contracts(?Group $g, string $day, string $type): Collection
    {
        if (! Modules::has('shares')) {
            return collect();
        }
        $teachers = $g ? self::teachers($g) : [];

        return Record::where('kind', 'contract')->where('is_active', true)->where('day', '<=', $day)->orderBy('day')->orderBy('id')->get()
            ->filter(fn (Record $r): bool => $g === null || $r->group_id === $g->id || ($r->group_id === null && in_array($r->data['member'], $teachers, true)))
            ->groupBy(fn (Record $r): string => $r->data['member'])
            // The newest agreement counts, whatever its type; the one for this group before the one for all.
            ->map(fn (Collection $of): Record => $of->where('group_id', $g?->id)->last() ?? $of->last())
            ->filter(fn (Record $r): bool => $r->data['type'] === $type)->values();
    }

    /** @return list<string> */
    public static function teachers(Group $g): array
    {
        $own = $g->teacher_id ? Member::whereKey($g->teacher_id)->value('uuid') : null;

        return array_values(array_unique(array_filter([$own, ...array_column($g->times ?? [], 'teacher')])));
    }

    private static function add(Record $c, ?int $group, string $period, string $kind, int $amount, int $base, string $ref, array $data = []): void
    {
        $amount === 0 || Share::where('ref', $ref)->exists() || Share::create(['member_id' => Member::need($c->data['member'])->id, 'group_id' => $group, 'period' => $period, 'kind' => $kind, 'amount' => $amount, 'base' => $base, 'rate' => $c->data['rate'], 'ref' => $ref, 'data' => ['contract' => $c->uuid] + $data]);
    }

    private static function month(Charge $c): string
    {
        return preg_match('/^\d{4}-\d{2}/', $c->period, $m) ? $m[0] : $c->due_on->format('Y-m');
    }

    private const HEADS = ['monthly', 'course', 'class', 'extra'];

    /** Money came in or went back for a charge. */
    public static function paid(Pay $p, Charge $c): void
    {
        if (! in_array($c->head, self::HEADS, true) || $c->group_id === null) {
            return;
        }
        foreach (self::contracts(Group::find($c->group_id), $c->due_on->format('Y-m-d'), 'আয়ের শতাংশ') as $k) {
            ($k->data['basis'] ?? '') === 'মোট বিল' || self::add($k, $c->group_id, self::month($c), 'percent', (int) round($p->amount * $k->data['rate'] / 100), $p->amount, "pay:$p->uuid:$k->uuid");
        }
    }

    /** A bill was written or changed. */
    public static function billed(Charge $c, int $amount, string $ref): void
    {
        if (! in_array($c->head, self::HEADS, true) || $c->group_id === null) {
            return;
        }
        foreach (self::contracts(Group::find($c->group_id), $c->due_on->format('Y-m-d'), 'আয়ের শতাংশ') as $k) {
            ($k->data['basis'] ?? '') === 'মোট বিল' && self::add($k, $c->group_id, self::month($c), 'percent', (int) round($amount * $k->data['rate'] / 100), $amount, "bill:$ref:$k->uuid");
        }
    }

    /** A class was held, or turned out not to have been. */
    public static function lesson(Lesson $l): void
    {
        $held = in_array($l->state, ['done', 'makeup'], true);
        $g = Group::find($l->group_id);
        foreach ($l->member_id ? self::contracts($g, $l->day->format('Y-m-d'), 'ক্লাস প্রতি') : [] as $k) {
            if (Member::need($k->data['member'])->id !== $l->member_id) {
                continue;
            }
            $now = (int) Share::where('ref', 'like', "lesson:$l->uuid:$k->uuid:%")->sum('amount');
            $want = $held ? (int) round($k->data['rate'] * 100) : 0;
            $n = Share::where('ref', 'like', "lesson:$l->uuid:$k->uuid:%")->count();
            self::add($k, $g->id, $l->day->format('Y-m'), 'class', $want - $now, 0, "lesson:$l->uuid:$k->uuid:$n");
        }
    }

    /** What is counted once a month: by students and as a salary. */
    public static function run(string $month): int
    {
        $before = Share::count();
        $last = date('Y-m-t', strtotime("$month-01"));
        foreach (Group::where('kind', 'batch')->where('state', 'active')->get() as $g) {
            foreach (self::contracts($g, $last, 'শিক্ষার্থী প্রতি') as $k) {
                $n = \App\Models\Enrolment::where('group_id', $g->id)->where('state', 'active')->where('joined_on', '<=', $last)->count();
                self::add($k, $g->id, $month, 'student', (int) round($n * $k->data['rate'] * 100), $n, "student:$month:$g->uuid:$k->uuid", ['students' => $n]);
            }
        }
        foreach (self::contracts(null, $last, 'মাসিক বেতন') as $k) {
            self::add($k, $k->group_id, $month, 'monthly', (int) round($k->data['rate'] * 100), 0, "monthly:$month:{$k->data['member']}");
        }

        return Share::count() - $before;
    }

    public static function balance(Member $m): int
    {
        return (int) Share::where('member_id', $m->id)->sum('amount');
    }
}
