<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Attempt;
use App\Models\Enrolment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Paper;
use App\Models\Record;
use App\Models\Result;
use App\Support\Tenant;
use Illuminate\Support\Collection;

/** From marks to totals, grades and places. No board rule is fixed here: an exam carries the limits it was made with, and the institute can change them. */
class Grader
{
    /** Ready sets to start from. An empty list of limits has to be filled in by the institute before results can be made. */
    public const TEMPLATES = [
        'gpa5' => ['name' => 'GPA ৫', 'way' => 'gpa', 'bands' => [[80, 'A+', 5], [70, 'A', 4], [60, 'A-', 3.5], [50, 'B', 3], [40, 'C', 2], [33, 'D', 1], [0, 'F', 0]], 'parts' => [['w', 'লিখিত', 70, 23], ['m', 'MCQ', 30, 10]]],
        'primary12' => ['name' => 'প্রাথমিক ১ম-২য়: ধারাবাহিক ৫০, সামষ্টিক ৫০', 'way' => 'percent', 'bands' => [], 'parts' => [['c', 'ধারাবাহিক', 50, 0], ['s', 'সামষ্টিক', 50, 0]]],
        'primary35' => ['name' => 'প্রাথমিক ৩য়-৫ম: ধারাবাহিক ৩০, সামষ্টিক ৭০', 'way' => 'percent', 'bands' => [], 'parts' => [['c', 'ধারাবাহিক', 30, 0], ['s', 'সামষ্টিক', 70, 0]]],
        'qawmi' => ['name' => 'কওমি', 'way' => 'average', 'bands' => [[null, 'মুমতাজ', null], [null, 'জায়্যিদ জিদ্দান', null], [null, 'জায়্যিদ', null], [null, 'মাকবুল', null], [0, 'রাসিব', null]], 'parts' => [['w', 'লিখিত', 100, 0]], 'fill' => true],
        'new69' => ['name' => '৬ষ্ঠ-৯ম, নতুন কাঠামো', 'way' => 'percent', 'bands' => [], 'parts' => [], 'fill' => true],
        'remark' => ['name' => 'শুধু মন্তব্য', 'way' => 'remark', 'bands' => [], 'parts' => []],
        'marks' => ['name' => 'শুধু নম্বর', 'way' => 'percent', 'bands' => [], 'parts' => [['w', 'লিখিত', 100, 0]]],
        'own' => ['name' => 'নিজের তৈরি', 'way' => 'average', 'bands' => [], 'parts' => [['w', 'লিখিত', 100, 0]]],
    ];

    /** @param array<string, mixed> $g */
    public static function ready(array $g): void
    {
        $empty = collect($g['bands'] ?? [])->contains(fn (array $b): bool => ! is_numeric($b[0] ?? null));
        if ($empty || (in_array($g['template'] ?? '', ['qawmi'], true) && empty($g['bands']))) {
            throw new Refused('GRADES', 'গ্রেডের সীমা এখনো ঠিক করা হয়নি। আপনাদের বোর্ডের নিয়ম দেখে প্রতিটি গ্রেডের সর্বনিম্ন নম্বর লিখুন।', 'The limits of the grades are not set yet. Enter the lowest mark of each grade from the rules of your board.');
        }
    }

    /** @param list<array{0: numeric, 1: string, 2: ?float}> $bands @return array{0: ?string, 1: ?float} */
    public static function band(array $bands, float $percent): array
    {
        usort($bands, fn (array $a, array $b): int => $b[0] <=> $a[0]);
        foreach ($bands as $b) {
            if ($percent + 0.0001 >= (float) $b[0]) {
                return [$b[1], isset($b[2]) ? (float) $b[2] : null];
            }
        }

        return [null, null];
    }

    /** Works out the results of one group. @return int how many students */
    public static function run(Exam $exam, Group $g): int
    {
        $rule = $exam->data['grading'];
        self::ready($rule);
        $papers = Paper::where('exam_id', $exam->id)->where('group_id', $g->id)->orderBy('id')->get()->load('subject');
        $people = Enrolment::where('group_id', $g->id)->whereIn('state', ['active', 'paused', 'done'])->get();
        $rows = [];
        foreach ($people as $e) {
            $rows[$e->id] = self::one($rule, $papers, $e);
        }
        $rows = array_filter($rows);
        // The average of several exams: each counts with its weight, this one with what is left.
        if ($combine = $exam->data['combine'] ?? []) {
            $rest = max(0, 100 - array_sum(array_column($combine, 'weight')));
            foreach ($combine as $c) {
                $other = Exam::byUuid($c['exam']);
                $old = $other ? Result::where('exam_id', $other->id)->whereIn('enrolment_id', array_keys($rows))->get()->keyBy('enrolment_id') : collect();
                foreach ($rows as $id => $row) {
                    $o = $old[$id] ?? null;
                    $rows[$id]['mix'] = ($row['mix'] ?? $row['percent'] * $rest / 100) + ($o && $o->full > 0 ? $o->total / $o->full * 100 * $c['weight'] / 100 : 0);
                    $rows[$id]['from'][] = ['name' => $other?->name, 'weight' => $c['weight'], 'percent' => $o && $o->full > 0 ? round($o->total / $o->full * 100, 2) : null];
                }
            }
            foreach ($rows as $id => $row) {
                $rows[$id]['percent'] = round($row['mix'], 2);
                [$name, $point] = self::band($rule['bands'] ?? [], $row['mix']);
                $row['failed'] > 0 || [$rows[$id]['grade'], $rows[$id]['gpa']] = [$name ?? $row['grade'], $rule['way'] === 'gpa' ? $point : null];
            }
        }
        // The best mark of every subject stands on the marksheet.
        $best = [];
        foreach ($rows as $row) {
            foreach ($row['subjects'] as $s) {
                $best[$s['name']] = max($best[$s['name']] ?? 0, $s['got'] ?? 0);
            }
        }
        $order = array_keys($rows);
        $weight = fn (int $id): array => [$rows[$id]['failed'] ? 0 : 1, $rows[$id]['gpa'] ?? 0, $rows[$id]['percent'], $rows[$id]['total']];
        usort($order, fn (int $a, int $b): int => $weight($b) <=> $weight($a));
        [$place, $last] = [0, null];
        $from = $exam->data['from'] ?? null;
        foreach ($order as $n => $id) {
            $weight($id) === $last || $place = $n + 1;
            $last = $weight($id);
            $row = $rows[$id];
            $e = $people->find($id);
            $r = Result::firstOrNew(['exam_id' => $exam->id, 'enrolment_id' => $id]);
            $r->fill(['group_id' => $g->id, 'student_id' => $e->student_id, 'total' => $row['total'], 'full' => $row['full'], 'gpa' => $row['gpa'], 'grade' => $row['grade'], 'place' => $row['absent'] ? null : $place, 'pin' => $r->pin ?? (string) random_int(100000, 999999),
                'data' => ['subjects' => array_map(fn (array $s): array => $s + ['best' => $best[$s['name']]], $row['subjects']), 'failed' => $row['failed'], 'percent' => $row['percent'], 'from' => $row['from'] ?? null, 'roll' => $e->roll,
                    'attendance' => $from ? Billing::presence($e, $from, now()->format('Y-m-d')) : null, 'remark' => $r->data['remark'] ?? null, 'behaviour' => $r->data['behaviour'] ?? null, 'fixed' => $r->data['fixed'] ?? null]])->save();
        }

        return count($rows);
    }

    /** @param array<string, mixed> $rule @param Collection<int, Paper> $papers @return array<string, mixed>|null */
    private static function one(array $rule, Collection $papers, Enrolment $e): ?array
    {
        $subjects = [];
        foreach ($papers as $p) {
            $m = $p->marks[$e->uuid] ?? null;
            // A subject the student does not have.
            if ($m === null && (($p->data['optional'] ?? false) || ($p->subject?->data['optional'] ?? false)) && ($e->data['optional'] ?? null) !== $p->subject?->uuid) {
                continue;
            }
            $got = $m === null || ($m['absent'] ?? false) ? null : array_sum(array_map(floatval(...), $m['parts'] ?? []));
            $full = array_sum(array_column($p->parts, 'full'));
            $missed = false;
            foreach ($p->parts as $part) {
                $missed = $missed || (($part['pass'] ?? 0) > 0 && (float) ($m['parts'][$part['id']] ?? 0) < (float) $part['pass']);
            }
            $key = $p->data['join'] ?? $p->uuid;
            $old = $subjects[$key] ?? null;
            $subjects[$key] = ['name' => $p->data['join'] ?? $p->name, 'full' => $full + ($old['full'] ?? 0), 'got' => $got === null && ($old['got'] ?? null) === null ? null : (float) $got + ($old['got'] ?? 0),
                'parts' => array_merge($old['parts'] ?? [], array_map(fn (array $part): array => ['name' => $part['name'], 'full' => $part['full'], 'got' => $m['parts'][$part['id']] ?? null], $p->parts)),
                'missed' => $missed || ($old['missed'] ?? false), 'absent' => (bool) ($m['absent'] ?? false), 'note' => $m['note'] ?? ($old['note'] ?? null), 'optional' => $p->subject !== null && ($e->data['optional'] ?? null) === $p->subject->uuid];
        }
        if ($subjects === []) {
            return null;
        }
        [$total, $full, $points, $count, $failed, $more] = [0, 0, 0, 0, 0, 0];
        foreach ($subjects as $key => $s) {
            $percent = $s['full'] > 0 ? ($s['got'] ?? 0) / $s['full'] * 100 : 0;
            [$grade, $point] = $rule['way'] === 'remark' ? [null, null] : self::band($rule['bands'] ?? [], $percent);
            $fail = $rule['way'] !== 'remark' && ($s['missed'] || $s['got'] === null || $percent < (float) ($rule['pass'] ?? 0) || ($rule['way'] === 'gpa' && $point !== null && $point <= 0));
            if ($fail && $rule['way'] === 'gpa') {
                [$grade, $point] = [self::band($rule['bands'], 0)[0] ?? 'F', 0.0];
            }
            $subjects[$key] += ['grade' => $grade, 'point' => $point, 'fail' => $fail && ! $s['optional']];
            $total += $s['got'] ?? 0;
            $full += $s['full'];
            if ($s['optional']) {
                $more += max(0, (float) $point - (float) ($rule['optional_less'] ?? 2));
            } else {
                $points += (float) $point;
                $count++;
                $failed += $fail ? 1 : 0;
            }
        }
        $percent = $full > 0 ? $total / $full * 100 : 0;
        $gpa = null;
        [$grade] = self::band($rule['bands'] ?? [], $percent);
        if ($rule['way'] === 'gpa') {
            $top = max(array_map(fn (array $b): float => (float) ($b[2] ?? 0), $rule['bands']) ?: [5]);
            $gpa = $failed || $count === 0 ? 0.0 : round(min($top, ($points + $more) / $count), 2);
            // The grade of an average of points is the grade whose point it reaches.
            $grade = $failed ? (self::band($rule['bands'], 0)[0] ?? 'F') : null;
            $bands = $rule['bands'];
            usort($bands, fn (array $a, array $b): int => $b[2] <=> $a[2]);
            foreach ($bands as $b) {
                $grade ??= $gpa + 0.0001 >= (float) $b[2] ? $b[1] : null;
            }
        } elseif ($failed && $rule['way'] === 'average' && ($rule['bands'] ?? [])) {
            $grade = self::band($rule['bands'], 0)[0];
        } elseif ($rule['way'] === 'remark') {
            $grade = null;
        }

        return ['subjects' => array_values($subjects), 'total' => round($total, 2), 'full' => $full, 'percent' => round($percent, 2), 'gpa' => $gpa, 'grade' => $grade, 'failed' => $failed, 'absent' => collect($subjects)->every(fn (array $s): bool => $s['got'] === null)];
    }

    /** Which teachers still owe marks. @return list<array<string, mixed>> */
    public static function missing(Exam $exam): array
    {
        return Paper::with('subject.teacher', 'group')->where('exam_id', $exam->id)->get()->map(function (Paper $p): array {
            $people = Enrolment::where('group_id', $p->group_id)->where('state', 'active')->pluck('uuid');

            return ['paper' => $p->uuid, 'name' => $p->name, 'group' => $p->group?->name.($p->group?->section ? ' '.$p->group->section : ''), 'teacher' => $p->subject?->teacher?->name, 'left' => $people->reject(fn (string $u): bool => isset($p->marks[$u]))->count(), 'all' => $people->count()];
        })->filter(fn (array $r): bool => $r['left'] > 0)->values()->all();
    }

    // ------------------------------------------------------------------ questions with a choice

    /** The number of a question on a sheet of another set, back in the order of the first one. */
    private static function key(Paper $p, string $set, int $n): ?array
    {
        return $p->data['sets'][$set][$n - 1] ?? null;
    }

    /** Points of the answers. Two marks for one question or none is no answer; a wrong one may cost something. @return array{score: float, right: int, wrong: int, empty: int, detail: array<int, array<string, mixed>>} */
    public static function choices(Paper $p, string $set, array $answers): array
    {
        $each = (float) ($p->data['each'] ?? 1);
        $minus = (float) ($p->data['minus'] ?? 0);
        [$right, $wrong, $empty, $detail] = [0, 0, 0, []];
        foreach (array_keys($p->data['sets'][$set] ?? []) as $i) {
            [$q, $good] = self::key($p, $set, $i + 1);
            $a = $answers[$i + 1] ?? null;
            $a = is_string($a) && $a !== '' ? $a : null;
            $ok = $a === null ? null : $a === $good;
            $ok === null ? $empty++ : ($ok ? $right++ : $wrong++);
            $detail[$q] = ['a' => $a, 'ok' => $ok];
        }

        return ['score' => round(max(0, $right * $each - $wrong * $minus), 2), 'right' => $right, 'wrong' => $wrong, 'empty' => $empty, 'detail' => $detail];
    }

    /** Scores an attempt and writes the mark where the marks of other exams are. */
    public static function attempt(Attempt $a): void
    {
        $p = Paper::findOrFail($a->paper_id);
        $set = $a->data['set'] ?? array_key_first($p->data['sets'] ?? ['ক' => []]);
        $s = self::choices($p, $set, $a->answers);
        $a->update(['score' => $s['score'], 'state' => 'done', 'data' => ['right' => $s['right'], 'wrong' => $s['wrong'], 'empty' => $s['empty'], 'detail' => $s['detail']] + ($a->data ?? [])]);
        $groups = array_filter([$p->group_id, ...Group::whereIn('uuid', $p->data['groups'] ?? [])->pluck('id')]);
        $e = Enrolment::where('student_id', $a->student_id)->whereIn('group_id', $groups)->first();
        if ($e) {
            $marks = $p->marks ?? [];
            $marks[$e->uuid] = ['parts' => [$p->parts[0]['id'] => $s['score']]];
            $p->update(['marks' => $marks]);
        }
    }

    /** Which questions most people got wrong, and which chapters. @return array{questions: list<array<string, mixed>>, chapters: list<array<string, mixed>>, people: int} */
    public static function weak(Paper $p): array
    {
        $all = Attempt::where('paper_id', $p->id)->where('state', 'done')->get();
        $texts = Record::where('kind', 'question')->whereIn('uuid', collect($p->data['questions'] ?? [])->pluck('q')->filter())->get()->keyBy('uuid');
        [$rows, $chapters] = [[], []];
        foreach ($p->data['questions'] ?? [] as $n => $q) {
            $right = $all->filter(fn (Attempt $a): bool => (bool) ($a->data['detail'][$n + 1]['ok'] ?? false))->count();
            $chapter = $q['chapter'] ?? $texts->get($q['q'] ?? '')?->data['chapter'] ?? '';
            $rows[] = ['n' => $n + 1, 'text' => $texts->get($q['q'] ?? '')?->data['text'], 'chapter' => $chapter, 'right' => $right, 'percent' => $all->count() ? round($right / $all->count() * 100) : 0];
            $chapters[$chapter]['right'] = ($chapters[$chapter]['right'] ?? 0) + $right;
            $chapters[$chapter]['all'] = ($chapters[$chapter]['all'] ?? 0) + $all->count();
        }
        usort($rows, fn (array $a, array $b): int => $a['percent'] <=> $b['percent']);

        return ['people' => $all->count(), 'questions' => $rows, 'chapters' => collect($chapters)->map(fn (array $c, string $name): array => ['name' => $name ?: 'অধ্যায় লেখা নেই', 'percent' => $c['all'] ? round($c['right'] / $c['all'] * 100) : 0])->sortBy('percent')->values()->all()];
    }
}
