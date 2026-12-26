<?php

namespace App\Services;

use App\Models\Recite;
use App\Models\Student;
use App\Support\Money;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** The map of the thirty paras of one pupil, what to hear today and how the week went. */
class Hifz
{
    /** @return list<int> pages of every para in the mushaf this institute reads from */
    public static function pages(): array
    {
        return array_map(intval(...), (array) (Tenant::institute()->setting('mushaf')['pages'] ?? []));
    }

    /** Paras that were known before they came here are in student.data.hifz.known. @param Collection<int, Recite>|null $all @return array<string, mixed> */
    public static function map(Student $s, ?Collection $all = null): array
    {
        $all ??= Recite::where('student_id', $s->id)->where('kind', '!=', 'gone')->orderBy('day')->orderBy('id')->get();
        $pages = self::pages();
        $known = (array) ($s->data['hifz']['known'] ?? []);
        $limit = (int) Tenant::institute()->setting('para_days');
        $paras = [];
        $done = 0;
        foreach ($pages as $i => $most) {
            $p = $i + 1;
            $of = $all->where('para', $p);
            $have = in_array($p, $known) ? array_fill(1, $most, true) : [];
            foreach ($of->where('kind', 'sabaq') as $r) {
                // A lesson that went badly is given again, so it is not known yet.
                for ($n = $r->data['from']; $r->quality !== 'weak' && $n <= min($most, $r->data['to']); $n++) {
                    $have[$n] = true;
                }
            }
            $last = $of->last();
            $count = count($have);
            $done += $count;
            $days = $last ? (int) $last->day->diffInDays(today()) : null;
            $paras[] = ['para' => $p, 'pages' => $most, 'have' => $count, 'quality' => $last?->quality, 'last' => $last?->day->format('Y-m-d'), 'days' => $days, 'old' => $count >= $most && ($days === null || $days >= $limit)];
        }
        $sum = array_sum($pages);
        // How fast it went in the last ninety days. An estimate, nothing more.
        $recent = $all->where('kind', 'sabaq')->filter(fn (Recite $r): bool => $r->quality !== 'weak' && $r->day->gte(today()->subDays(90)));
        $learned = $recent->sum(fn (Recite $r): int => $r->data['to'] - $r->data['from'] + 1);
        $span = $recent->isEmpty() ? 0 : max(7, (int) $recent->min('day')->diffInDays(today()) + 1);
        $end = $learned > 0 && $done < $sum ? CarbonImmutable::today()->addDays((int) ceil(($sum - $done) / ($learned / $span))) : null;

        return ['paras' => $paras, 'done' => $done, 'pages' => $sum, 'end' => $end?->format('Y-m'), 'hear' => self::hear($paras)];
    }

    /** The two whole paras that were not heard for the longest time. @param list<array<string, mixed>> $paras @return list<int> */
    private static function hear(array $paras): array
    {
        return collect($paras)->filter(fn (array $p): bool => $p['have'] >= $p['pages'] && $p['days'] !== 0)->sortByDesc(fn (array $p): int => ($p['days'] ?? 9999) + ($p['quality'] === 'weak' ? 7 : 0))->take(2)->pluck('para')->values()->all();
    }

    /** The week in one sentence, for the guardian. */
    public static function week(Student $s): string
    {
        $all = Recite::where('student_id', $s->id)->where('kind', '!=', 'gone')->where('day', '>', today()->subDays(7))->get();
        $words = (array) Tenant::institute()->setting('hifz_words');
        $new = $all->where('kind', 'sabaq')->where('quality', '!=', 'weak');
        $n = fn (int $x): string => Money::digits((string) $x);
        $map = self::map($s);

        return implode(' ', array_filter([
            "{$words['sabaq']} ".$n($new->sum(fn (Recite $r): int => $r->data['to'] - $r->data['from'] + 1)).' পৃষ্ঠা',
            $new->isNotEmpty() ? '(পারা '.$n($new->last()->para).')।' : '।',
            "{$words['old']} ".$n($all->whereIn('kind', ['old', 'seven'])->pluck('para')->unique()->count()).' পারা শুনিয়েছে।',
            'ভুল '.$n((int) $all->sum('mistakes')).', আটকেছে '.$n((int) $all->sum('stuck')).' বার।',
            'মোট মুখস্থ '.$n($map['done']).' পৃষ্ঠা।',
        ]));
    }
}
