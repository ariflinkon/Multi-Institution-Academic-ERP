<?php

namespace App\Services\Acts;

use App\Models\Group;
use App\Models\Member;
use App\Models\Record;

/** Whether a room or a teacher is taken at a time: by a batch or by the timetable. */
class Clash
{
    /** @return array{bn: string, en: string}|null */
    public static function with(int $day, string $from, string $to, ?string $room, ?string $teacher, ?string $not = null, ?string $starts = null, ?string $ends = null, ?string $group = null): ?array
    {
        $hits = function (string $a, string $b) use ($from, $to): bool {
            return $a < $to && $b > $from;
        };
        $say = function (string $what, string $name) use ($from, $to): array {
            return ['bn' => "$what এই সময়ে ($from-$to) \"$name\"-এ আছে।", 'en' => "Taken at this time ($from-$to) by \"$name\"."];
        };
        foreach (Group::where('state', 'active')->whereNotNull('times')->when($not, fn ($q) => $q->where('uuid', '!=', $not))->get() as $g) {
            // A batch that ended before the other starts is not in the way.
            if (($g->ends_on && $starts && $g->ends_on->format('Y-m-d') < $starts) || ($ends && $g->starts_on && $g->starts_on->format('Y-m-d') > $ends)) {
                continue;
            }
            $own = $g->teacher_id ? Member::whereKey($g->teacher_id)->value('uuid') : null;
            foreach ($g->times ?? [] as $t) {
                if ((int) $t['day'] !== $day || ! $hits($t['from'], $t['to'])) {
                    continue;
                }
                if ($room && ($t['room'] ?? $g->room) === $room) {
                    return $say('কক্ষটি', $g->name);
                }
                if ($teacher && ($t['teacher'] ?? $own) === $teacher) {
                    return $say('শিক্ষক', $g->name);
                }
            }
        }
        foreach (Record::where('kind', 'slot')->where('is_active', true)->when($not, fn ($q) => $q->where('uuid', '!=', $not))->get() as $r) {
            if ((int) $r->data['weekday'] !== $day || ! $hits($r->data['from'], $r->data['to'])) {
                continue;
            }
            $name = Group::find($r->group_id)?->name ?? '';
            if ($room && ($r->data['room'] ?? null) === $room) {
                return $say('কক্ষটি', $name);
            }
            if ($teacher && ($r->data['member'] ?? null) === $teacher) {
                return $say('শিক্ষক', $name);
            }
            if ($group && $r->data['group'] === $group) {
                return $say('শ্রেণিটির আরেকটি ক্লাস', $name);
            }
        }

        return null;
    }
}
