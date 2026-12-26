<?php

namespace App\Services;

use App\Models\Entry;
use App\Models\Meal;
use App\Models\Record;
use App\Support\Tenant;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/** Who eats today. Everybody with a bed eats every meal until somebody writes that they do not. */
class Kitchen
{
    /** @return Collection<int, int> the ids of the students who live here on this day */
    public static function boarders(string $day): Collection
    {
        return Record::where('kind', 'bed')->where('is_active', true)->where('day', '<=', $day)->get()->filter(fn (Record $r): bool => ($r->data['to'] ?? null) === null || $r->data['to'] >= $day)->pluck('student_id')->unique()->values();
    }

    /** @return array<string, array{students: int, guests: int, off: int}> */
    public static function day(string $day): array
    {
        $who = self::boarders($day);
        $marks = Meal::where('day', $day)->whereIn('student_id', $who)->get();
        $guests = Record::where('kind', 'guestmeal')->where('is_active', true)->where('day', $day)->get();
        $all = [];
        foreach ((array) Tenant::institute()->setting('meals') as $key => $name) {
            $off = $marks->filter(fn (Meal $m): bool => ($m->marks[$key] ?? true) === false)->count();
            $all[$key] = ['students' => $who->count() - $off, 'guests' => (int) $guests->filter(fn (Record $r): bool => $r->data['meal'] === $name)->sum(fn (Record $r): int => (int) $r->data['count']), 'off' => $off];
        }

        return $all;
    }

    /** How many meals a student had, a breakfast counting less than a lunch. */
    public static function eaten(int $student, CarbonInterface $from, CarbonInterface $to): float
    {
        $weights = (array) Tenant::institute()->setting('meal_weight');
        $beds = Record::where('kind', 'bed')->where('student_id', $student)->get();
        $marks = Meal::where('student_id', $student)->whereBetween('day', [$from->format('Y-m-d'), $to->format('Y-m-d')])->get()->keyBy(fn (Meal $m): string => $m->day->format('Y-m-d'));
        $sum = 0.0;
        foreach (CarbonPeriod::create($from, $to) as $d) {
            $day = $d->format('Y-m-d');
            if ($beds->contains(fn (Record $r): bool => $r->day->format('Y-m-d') <= $day && (($r->data['to'] ?? null) === null || $r->data['to'] >= $day))) {
                foreach ($weights as $key => $w) {
                    $sum += ($marks[$day]->marks[$key] ?? true) === false ? 0 : (float) $w;
                }
            }
        }

        return $sum;
    }

    /** What one meal cost in a month: the shopping of the kitchen by all meals eaten. @return array{spent: int, meals: float, rate: int} */
    public static function rate(CarbonInterface $from, CarbonInterface $to): array
    {
        $spent = -(int) Entry::where('head', 'বাজার ও রান্না')->whereBetween('day', [$from->format('Y-m-d'), $to->format('Y-m-d')])->sum('amount');
        $meals = Record::where('kind', 'bed')->pluck('student_id')->unique()->sum(fn (int $id): float => self::eaten($id, $from, $to));
        $weights = array_combine(array_values((array) Tenant::institute()->setting('meals')), array_values((array) Tenant::institute()->setting('meal_weight')));
        $meals += Record::where('kind', 'guestmeal')->where('is_active', true)->whereBetween('day', [$from->format('Y-m-d'), $to->format('Y-m-d')])->get()->sum(fn (Record $r): float => $r->data['count'] * ($weights[$r->data['meal']] ?? 1));

        return ['spent' => $spent, 'meals' => $meals, 'rate' => $meals > 0 ? (int) round($spent / $meals) : 0];
    }
}
