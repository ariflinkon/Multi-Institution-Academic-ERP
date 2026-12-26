<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\Branch;
use App\Models\Charge;
use App\Models\Enrolment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Lesson;
use App\Models\Member;
use App\Models\Paper;
use App\Models\Pay;
use App\Models\Receipt;
use App\Models\Record;
use App\Models\Result;
use App\Models\Seen;
use App\Models\Sheet;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Talk;
use App\Services\Acts\Exams;
use App\Support\Kinds;
use App\Support\Modules;
use App\Support\Reach;
use App\Support\Tenant;
use Illuminate\Support\Collection;

/** Everything a guardian or a student sees, worked out on the server for their own children only. */
class FamilyView
{
    /** @return array<string, mixed> */
    public static function all(Member $me): array
    {
        $kids = Reach::children($me);
        $groups = Group::with('teacher')->whereIn('id', Reach::groups($me))->get()->keyBy('id');
        $names = Member::whereIn('role', Member::STAFF)->pluck('name', 'uuid');
        $guardian = $me->role === 'guardian';

        return [
            'children' => $kids->map(fn (Student $s): array => self::child($s, $me, $groups))->values()->all(),
            'notices' => self::notices($kids, $groups, $guardian),
            'surveys' => $guardian && Modules::has('surveys') ? self::surveys($me) : [],
            'meetings' => $guardian && Modules::has('meetings') ? self::meetings($names) : [],
            'dates' => Modules::has('targets') ? Record::where('kind', 'examdate')->where('is_active', true)->get()->map(fn (Record $r): array => ['uuid' => $r->uuid] + $r->data)->all() : [],
            'holidays' => Record::where('kind', 'holiday')->where('is_active', true)->where('day', '>=', today()->subDays(40))->orderBy('day')->get()->map(fn (Record $r): array => $r->data)->all(),
            'events' => Kinds::is('event') ? Record::where('kind', 'event')->where('is_active', true)->where('day', '>=', today()->subDays(30))->orderBy('day')->get()->map(fn (Record $r): array => $r->data)->all() : [],
            'extra' => Modules::has('extra') ? Group::where('kind', 'extra')->where('state', 'active')->get()->map(fn (Group $g): array => ['uuid' => $g->uuid, 'name' => $g->name, 'fees' => $g->fees, 'times' => $g->times, 'classes' => $g->data['classes'] ?? null])->all() : [],
            'pay' => ['banks' => array_map(fn (array $b): string => $b['name'], (array) Tenant::institute()->setting('banks')), 'online' => Tenant::institute()->secrets['gateway'] ?? null],
            'staff' => $guardian ? Member::whereIn('role', ['head', 'teacher', 'warden', 'office', 'accountant', 'driver', 'gate', 'librarian'])->where('is_active', true)->get(['uuid', 'name', 'role'])->all() : [],
            'branches' => Branch::where('is_active', true)->get(['uuid', 'name', 'phone', 'address'])->all(),
        ];
    }

    /** @param Collection<int, Group> $groups @return array<string, mixed> */
    private static function child(Student $s, Member $me, Collection $groups): array
    {
        $on = Enrolment::where('student_id', $s->id)->whereIn('state', ['active', 'paused', 'waiting', 'done'])->orderByDesc('id')->get();
        $now = $on->whereIn('state', ['active', 'paused', 'waiting']);
        $ids = $now->pluck('group_id')->all();
        $guardian = $me->role === 'guardian';
        // Money is for the guardian, and for a student who is grown up.
        $money = $guardian || Notify::adult($s);
        $sheets = Sheet::whereIn('group_id', $ids)->where('day', '>=', today()->subDays(45))->orderBy('day')->get();
        $subjects = Subject::whereIn('group_id', $ids)->get()->keyBy('id');
        $teachers = Member::whereIn('role', Member::STAFF)->pluck('name', 'id');
        $kinds = array_values(array_filter(Kinds::names(), fn (string $k): bool => Kinds::is($k) && Kinds::guardian($k) !== null && ($guardian || in_array($k, ['material', 'handin', 'slot', 'plan', 'target', 'examdate'], true))));

        return [
            'uuid' => $s->uuid, 'name' => $s->name, 'code' => $s->code, 'photo' => $s->photo, 'born_on' => $s->born_on?->format('Y-m-d'), 'adult' => Notify::adult($s), 'consents' => $s->consents ? array_map(fn (array $c): array => ['on' => $c['on'], 'by' => $c['by']], $s->consents) : null,
            'groups' => $now->map(fn (Enrolment $e): array => ['enrolment' => $e->uuid, 'group' => $groups[$e->group_id]?->uuid, 'kind' => $groups[$e->group_id]?->kind, 'name' => trim($groups[$e->group_id]?->name.' '.$groups[$e->group_id]?->section), 'roll' => $e->roll, 'state' => $e->state, 'teacher' => $groups[$e->group_id]?->teacher?->name, 'times' => $groups[$e->group_id]?->times])->values()->all(),
            'days' => $sheets->flatMap(fn (Sheet $x): array => ($e = $now->firstWhere('group_id', $x->group_id)) && isset($x->marks[$e->uuid]) ? [['day' => $x->day->format('Y-m-d'), 'slot' => $x->slot, 'group' => $groups[$x->group_id]->uuid, 'mark' => $x->marks[$e->uuid][0], 'time' => $x->marks[$e->uuid][1] ?? null, 'why' => $x->marks[$e->uuid][2] ?? null]] : [])->values()->all(),
            'lessons' => Lesson::whereIn('group_id', $ids)->where('day', '>=', today()->subDays(21))->orderByDesc('day')->orderByDesc('id')->limit(80)->get()->map(fn (Lesson $l): array => ['uuid' => $l->uuid, 'group' => $groups[$l->group_id]->uuid, 'day' => $l->day->format('Y-m-d'), 'state' => $l->state, 'subject' => $subjects[$l->subject_id]->name ?? null, 'teacher' => $teachers[$l->member_id] ?? null, 'title' => $l->title, 'homework' => $l->homework, 'data' => array_intersect_key($l->data ?? [], array_flip(['files', 'voice', 'due', 'why', 'make_on']))])->all(),
            'records' => self::records($s, $kinds, $ids),
            'hifz' => Modules::has('hifz') && $now->contains(fn (Enrolment $e): bool => $groups[$e->group_id]?->kind === 'hifz') ? Hifz::map($s) + ['week' => Hifz::week($s)] : null,
            'results' => self::results($s),
            'exams' => self::exams($s, $now, $groups),
            'tests' => Modules::has('online') ? self::tests($s) : [],
            'bills' => $money ? self::bills($s) : null, 'due' => $money ? (int) Book::dues(null, $s->id)->sum() : null, 'ahead' => $money ? Book::advance($s->id) : null,
            'receipts' => $money ? self::receipts($s) : null,
            'pocket' => $guardian && Modules::has('hostel') ? (int) \App\Models\Entry::where('kind', 'pocket')->where('party', $s->uuid)->sum('amount') : null,
            'talks' => $guardian && Modules::has('talks') ? Talk::with('member')->where('student_id', $s->id)->where('is_active', true)->latest('id')->limit(60)->get()->reverse()->map(self::talk(...))->values()->all() : [],
            'qna' => Modules::has('qna') ? Talk::with('member')->whereIn('group_id', $ids)->where('is_active', true)->latest('id')->limit(200)->get()->reverse()->map(fn (Talk $t): array => self::talk($t) + ['group' => $groups[$t->group_id]->uuid, 'thread' => $t->thread])->values()->all() : [],
        ];
    }

    /** @return array<string, mixed> */
    private static function talk(Talk $t): array
    {
        return ['uuid' => $t->uuid, 'body' => $t->body, 'file' => $t->file, 'side' => $t->side, 'by' => $t->member?->name, 'mine' => $t->member_id === Tenant::member()?->id, 'at' => $t->created_at->toIso8601String()];
    }

    /** Lines about this child, and lines for its groups. @param list<string> $kinds @param list<int> $groups @return array<string, list<array<string, mixed>>> */
    private static function records(Student $s, array $kinds, array $groups): array
    {
        $all = Record::whereIn('kind', array_diff($kinds, ['notice', 'survey', 'meeting', 'examdate', 'holiday', 'event', 'course', 'club', 'ceremony', 'route']))->where('is_active', true)
            ->where(fn ($q) => $q->where('student_id', $s->id)->orWhere(fn ($q) => $q->whereNull('student_id')->whereIn('group_id', $groups)))
            ->where(fn ($q) => $q->whereNull('day')->orWhere('day', '>=', today()->subDays(400)))->orderByDesc('id')->limit(600)->get();
        $names = Member::whereIn('role', Member::STAFF)->pluck('name', 'uuid');

        return $all->groupBy('kind')->map(fn (Collection $of, string $kind): array => $of->map(function (Record $r) use ($kind, $s, $names): array {
            $data = $r->data;
            isset($data['member']) && $data['member_name'] = $names[$data['member']] ?? null;
            // Who else got a sheet, and who pays for the child, is nobody's business here.
            $kind === 'handout' && $data = ['got' => in_array($s->uuid, $data['got'] ?? [], true), 'name' => Record::byUuid($data['good'])?->data['name'], 'day' => $data['day']];
            $kind === 'sponsor' && $data = ['monthly' => $data['monthly']];
            $kind === 'loan' && $data['title'] = Record::byUuid($data['book'])?->data['title'];
            $kind === 'bed' && $data['room_name'] = Record::byUuid($data['room'])?->data['name'];
            $kind === 'rider' && $data['route_data'] = Record::byUuid($data['route'])?->data;

            return ['uuid' => $r->uuid, 'day' => $r->day?->format('Y-m-d'), 'state' => $r->state, 'data' => $data];
        })->values()->all())->all();
    }

    /** Only results that are published. @return list<array<string, mixed>> */
    private static function results(Student $s): array
    {
        $show = (bool) Tenant::institute()->setting('show_place');

        return Result::with('exam')->where('student_id', $s->id)->whereHas('exam', fn ($q) => $q->where('state', 'published'))->latest('id')->limit(30)->get()->map(fn (Result $r): array => self::result($r, $show))->all();
    }

    /** @return array<string, mixed> */
    public static function result(Result $r, bool $place): array
    {
        $g = Group::find($r->group_id);

        return ['uuid' => $r->uuid, 'exam' => $r->exam->name, 'kind' => $r->exam->kind, 'series' => $r->exam->data['series'] ?? null, 'on' => $r->exam->published_at?->format('Y-m-d'), 'group' => trim($g?->name.' '.$g?->section), 'total' => $r->total, 'full' => $r->full, 'gpa' => $r->gpa, 'grade' => $r->grade, 'place' => $place && ! ($r->exam->data['hide_place'] ?? false) ? $r->place : null, 'data' => array_diff_key($r->data, ['fixed' => 1]), 'way' => $r->exam->data['grading']['way'] ?? null];
    }

    /** The timetable of exams that are coming, with the seat. @param Collection<int, Enrolment> $on @param Collection<int, Group> $groups @return list<array<string, mixed>> */
    private static function exams(Student $s, Collection $on, Collection $groups): array
    {
        return Paper::with('exam')->whereIn('group_id', $on->pluck('group_id'))->where('day', '>=', today())->orderBy('day')->orderBy('starts')->get()->filter(fn (Paper $p): bool => ! ($p->data['gone'] ?? false))->map(function (Paper $p) use ($on): array {
            $e = $on->firstWhere('group_id', $p->group_id);

            return ['exam' => $p->exam->name, 'name' => $p->name, 'day' => $p->day->format('Y-m-d'), 'starts' => $p->starts, 'minutes' => $p->minutes, 'seat' => $p->exam->data['seats'][$e->uuid] ?? null, 'room' => $p->data['room'] ?? null];
        })->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private static function tests(Student $s): array
    {
        $done = Attempt::with('paper')->where('student_id', $s->id)->get()->keyBy('paper_id');

        return Paper::with('exam')->where('data->online', true)->latest('id')->limit(100)->get()->filter(fn (Paper $p): bool => Exams::mine($p, $s))->map(function (Paper $p) use ($done): array {
            $a = $done[$p->id] ?? null;

            return ['paper' => $p->uuid, 'exam' => $p->exam->name, 'name' => $p->name, 'count' => count($p->data['questions'] ?? []), 'minutes' => $p->minutes, 'open' => $p->data['open'] ?? null, 'shut' => $p->data['shut'] ?? null, 'state' => $a?->state, 'closed' => $p->exam->state === 'published', 'attempt' => $a?->state === 'done' ? $a->uuid : null, 'score' => $a?->score, 'full' => $p->parts[0]['full'] ?? 0];
        })->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private static function bills(Student $s): array
    {
        $dues = Book::dues(null, $s->id);
        $all = Charge::where('student_id', $s->id)->orderByDesc('due_on')->orderByDesc('id')->limit(120)->get();

        return $all->map(fn (Charge $c): array => ['uuid' => $c->uuid, 'label' => $c->label, 'amount' => $c->amount, 'less' => $c->discount, 'why' => $c->data['why'] ?? [], 'due' => $dues[$c->id], 'due_on' => $c->due_on->format('Y-m-d')])->all();
    }

    /** @return list<array<string, mixed>> */
    private static function receipts(Student $s): array
    {
        $ids = Pay::where('student_id', $s->id)->pluck('receipt_id');

        return Receipt::whereIn('id', $ids)->latest('id')->limit(40)->get()->map(fn (Receipt $r): array => ['no' => $r->no, 'day' => $r->day->format('Y-m-d'), 'total' => $r->total, 'token' => $r->token, 'cancelled' => $r->cancels_id !== null || Receipt::where('cancels_id', $r->id)->exists()])->all();
    }

    /** @param Collection<int, Student> $kids @param Collection<int, Group> $groups @return list<array<string, mixed>> */
    private static function notices(Collection $kids, Collection $groups, bool $guardian): array
    {
        $seen = Seen::where('member_id', Tenant::member()->id)->pluck('subject')->flip();
        $owing = null;

        return Record::where('kind', 'notice')->where('is_active', true)->where('day', '>=', today()->subDays(120))->latest('id')->limit(100)->get()->filter(function (Record $r) use ($kids, $groups, $guardian, &$owing): bool {
            $to = $r->data['to'] ?? ['type' => 'all'];

            return match ($to['type']) {
                'all' => true, 'groups' => $groups->pluck('uuid')->intersect($to['ids'])->isNotEmpty(), 'students' => $kids->pluck('uuid')->intersect($to['ids'])->isNotEmpty(),
                // Whoever owes is told alone, and never the child.
                'due' => $guardian && $kids->pluck('id')->intersect(($owing ??= Book::owing())->keys())->isNotEmpty(),
                default => false,
            };
        })->map(fn (Record $r): array => ['uuid' => $r->uuid, 'day' => $r->day->format('Y-m-d'), 'title' => $r->data['title'], 'body' => $r->data['body'], 'file' => $r->data['file'] ?? null, 'seen' => isset($seen[$r->uuid])])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private static function surveys(Member $me): array
    {
        $done = Seen::where('member_id', $me->id)->whereNotNull('data')->pluck('subject')->flip();

        return Record::where('kind', 'survey')->where('is_active', true)->get()->filter(fn (Record $r): bool => ($r->data['until'] ?? '9999') >= today()->format('Y-m-d') && ! isset($done[$r->uuid]))->map(fn (Record $r): array => ['uuid' => $r->uuid] + $r->data)->values()->all();
    }

    /** @param Collection<string, string> $names @return list<array<string, mixed>> */
    private static function meetings(Collection $names): array
    {
        return Record::where('kind', 'meeting')->where('is_active', true)->where('day', '>=', today())->get()->map(fn (Record $r): array => ['uuid' => $r->uuid, 'taken' => Record::where('kind', 'booking')->where('is_active', true)->where('data->meeting', $r->uuid)->get()->map(fn (Record $b): string => $b->data['member'].'|'.$b->data['time'])->all(), 'teachers' => collect($r->data['members'] ?? [])->map(fn (string $u): array => ['uuid' => $u, 'name' => $names[$u] ?? ''])->all()] + $r->data)->all();
    }
}
