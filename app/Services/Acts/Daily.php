<?php

namespace App\Services\Acts;

use App\Exceptions\Refused;
use App\Models\Enrolment;
use App\Models\Group;
use App\Models\Lesson;
use App\Models\Meal;
use App\Models\Member;
use App\Models\Recite;
use App\Models\Sheet;
use App\Models\StaffDay;
use App\Models\Student;
use App\Models\Subject;
use App\Services\Notify;
use App\Services\Shares;
use App\Support\In;
use App\Support\Money;
use App\Support\Reach;
use App\Support\Tenant;
use Carbon\CarbonImmutable;

/** What is written down every day: who came, what was taught, what was recited, who ate. */
class Daily
{
    /** P there, L late, A absent, E on leave, G went early. Each mark: [letter, time?, reason?]. */
    private const MARKS = ['P', 'L', 'A', 'E', 'G'];

    /**
     * Marks of a group for a day. Two phones can mark the same group: marks are joined student by student, and the later one counts.
     * Every mark carries the moment it was made, so an old one that arrives late does not cover a newer one.
     */
    public function mark(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'group' => 'required|uuid', 'day' => 'required|date_format:Y-m-d', 'slot' => 'nullable|string|max:12', 'marks' => 'required|array|max:600', 'marks.*' => 'array|max:3']);
        // The driver writes only who gets on and off the bus.
        $me = Tenant::member();
        $me === null || $me->can('attend') || str_starts_with($d['slot'] ?? '', 'bus:') || Reach::no();
        $g = Reach::group(Group::need($d['group']));
        $d['day'] <= today()->format('Y-m-d') || throw new Refused('FUTURE', 'আগামী দিনের হাজিরা দেওয়া যায় না।', 'You cannot mark a day that has not come.');
        $people = Enrolment::with('student')->where('group_id', $g->id)->whereIn('uuid', array_keys($d['marks']))->get()->keyBy('uuid');
        $s = Sheet::where(['group_id' => $g->id, 'day' => $d['day'], 'slot' => $d['slot'] ?? ''])->first() ?? new Sheet(['uuid' => $d['uuid'], 'group_id' => $g->id, 'day' => $d['day'], 'slot' => $d['slot'] ?? '', 'marks' => []]);
        $marks = $s->marks;
        $time = $at->getTimestamp();
        $away = [];
        foreach ($d['marks'] as $uuid => $m) {
            if (! isset($people[$uuid]) || ! in_array($m[0] ?? null, self::MARKS, true) || ($marks[$uuid][3] ?? 0) > $time) {
                continue;
            }
            $before = $marks[$uuid][0] ?? null;
            $marks[$uuid] = [$m[0], isset($m[1]) ? mb_substr((string) $m[1], 0, 5) : null, isset($m[2]) ? mb_substr((string) $m[2], 0, 120) : ($marks[$uuid][2] ?? null), $time];
            $m[0] === 'A' && $before !== 'A' && $away[] = $people[$uuid];
        }
        $s->fill(['marks' => $marks, 'member_id' => Tenant::member()?->id])->save();
        // Only today and yesterday: a register that is filled in afterwards wakes nobody up.
        if (($d['slot'] ?? '') === '' && $d['day'] >= today()->subDay()->format('Y-m-d')) {
            foreach ($away as $e) {
                Notify::family($e->student, 'absent', 'আজ অনুপস্থিত', ['day' => Money::day(CarbonImmutable::parse($d['day']))], '/child/'.$e->student->uuid, "absent:{$e->student->uuid}:{$d['day']}");
            }
        }

        return ['sheet' => $s->uuid];
    }

    /** An identity card was read by a phone at the door: the child is there, in every group that meets today. */
    public function scan(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'code' => 'required|string|max:60', 'group' => 'nullable|uuid', 'way' => 'nullable|in:in,out']);
        $code = preg_replace('/^GXA:/', '', $d['code']);
        $s = Student::where('uuid', $code)->orWhere('code', strtoupper($code))->first();
        if ($s === null) {
            $m = Member::where('uuid', $code)->whereIn('role', Member::STAFF)->first() ?? throw new Refused('CARD', 'এই কার্ড এখানকার কোনো শিক্ষার্থী বা স্টাফের নয়।', 'This card belongs to nobody here.');
            self::came($m, $at, $d['way'] ?? 'in');

            return ['name' => $m->name, 'staff' => true];
        }
        $on = Enrolment::with('group')->where('student_id', $s->id)->where('state', 'active')->when($d['group'] ?? null, fn ($q, $g) => $q->where('group_id', Group::need($g)->id))->get();
        $on->isEmpty() && throw new Refused('CARD', "$s->name এই শ্রেণি বা ব্যাচে নেই।", 'This student is not in this group.');
        $late = false;
        foreach ($on as $e) {
            $late = self::late($e->group, $at);
            $this->markOne($e, ($d['way'] ?? 'in') === 'out' ? 'G' : ($late ? 'L' : 'P'), $at);
        }

        return ['name' => $s->name, 'student' => $s->uuid, 'late' => $late];
    }

    /** A batch has its own hour, with a quarter of an hour to come; a class has the hour of the institute. */
    public static function late(Group $g, CarbonImmutable $at): bool
    {
        $today = collect($g->times ?? [])->where('day', $at->dayOfWeek)->sortBy('from')->first();
        $end = $today ? CarbonImmutable::parse($at->format('Y-m-d ').$today['from'])->addMinutes(15)->format('H:i') : (string) Tenant::institute()->setting('late_after');

        return $at->format('H:i') > $end;
    }

    /** A mark from a card or a machine. The first arrival of a day counts; leaving is written beside it. */
    public function markOne(Enrolment $e, string $mark, CarbonImmutable $at): void
    {
        $s = Sheet::firstOrNew(['group_id' => $e->group_id, 'day' => $at->format('Y-m-d'), 'slot' => ''], ['marks' => []]);
        $marks = $s->marks;
        $old = $marks[$e->uuid] ?? null;
        if ($mark === 'G' ? ! in_array($old[0] ?? null, ['P', 'L'], true) : in_array($old[0] ?? null, ['P', 'L'], true)) {
            return;
        }
        $marks[$e->uuid] = [$mark, $at->format('H:i'), $old[2] ?? null, $at->getTimestamp()];
        $s->fill(['marks' => $marks, 'member_id' => Tenant::member()?->id])->save();
    }

    public static function came(Member $m, CarbonImmutable $at, string $way = 'in'): void
    {
        $s = StaffDay::firstOrNew(['member_id' => $m->id, 'day' => $at->format('Y-m-d')], ['state' => 'P']);
        $time = $at->format('H:i');
        if ($way === 'in' && ! $s->came) {
            $s->came = $time;
            $s->state = $time > (string) Tenant::institute()->setting('staff_late_after') ? 'L' : 'P';
        } elseif ($s->came && $time > $s->came) {
            $s->went = $time;
        }
        $s->save();
    }

    public function staffDay(array $d): array
    {
        $d = In::check($d, ['member' => 'required|uuid', 'day' => 'required|date_format:Y-m-d|before_or_equal:today', 'state' => 'required|in:P,L,A,E', 'came' => 'nullable|date_format:H:i', 'went' => 'nullable|date_format:H:i', 'note' => 'nullable|string|max:200']);
        $m = Member::need($d['member']);
        StaffDay::updateOrCreate(['member_id' => $m->id, 'day' => $d['day']], ['state' => $d['state'], 'came' => $d['came'] ?? null, 'went' => $d['went'] ?? null, 'note' => $d['note'] ?? null]);

        return ['ok' => true];
    }

    /** A class: what was taught, the homework, whether it was held at all. */
    public function lesson(array $d): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'group' => 'required|uuid', 'subject' => 'nullable|uuid', 'member' => 'nullable|uuid', 'day' => 'required|date_format:Y-m-d', 'state' => 'required|in:done,cancelled,makeup', 'title' => 'nullable|string|max:300', 'homework' => 'nullable|string|max:4000',
            'data' => 'nullable|array', 'data.files' => 'nullable|array|max:10', 'data.files.*' => 'uuid', 'data.voice' => 'nullable|uuid', 'data.due' => 'nullable|date_format:Y-m-d', 'data.why' => 'nullable|string|max:200', 'data.for' => 'nullable|uuid', 'data.pages' => 'nullable|integer|min:0', 'data.slot' => 'nullable|string|max:40', 'data.make_on' => 'nullable|date_format:Y-m-d']);
        $g = Reach::group(Group::need($d['group']));
        $l = Lesson::byUuid($d['uuid']) ?? new Lesson(['uuid' => $d['uuid']]);
        $new = ! $l->exists;
        $l->fill(['group_id' => $g->id, 'subject_id' => isset($d['subject']) ? Subject::need($d['subject'])->id : null, 'member_id' => isset($d['member']) ? Member::need($d['member'])->id : Tenant::member()?->id, 'day' => $d['day'], 'state' => $d['state'], 'title' => $d['title'] ?? null, 'homework' => $d['homework'] ?? null, 'data' => $d['data'] ?? null])->save();
        Shares::lesson($l);
        if ($d['state'] === 'cancelled' && $new) {
            foreach (Notify::students(['type' => 'groups', 'ids' => [$g->uuid]]) as $s) {
                Notify::family($s, 'notice', 'ক্লাস বাতিল', ['title' => $g->name.', '.Money::day(CarbonImmutable::parse($d['day'])).' এর ক্লাস হবে না', 'body' => $d['data']['why'] ?? ''], '/child/'.$s->uuid, "lesson:$l->uuid:$s->uuid");
            }
        }

        return ['lesson' => $l->uuid];
    }

    /** What the pupils of a teacher recited, many at once. Each line has a uuid from the device, so nothing is counted twice. */
    public function recite(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['day' => 'required|date_format:Y-m-d|before_or_equal:today', 'lines' => 'required|array|min:1|max:120', 'lines.*.uuid' => 'required|uuid', 'lines.*.student' => 'required|uuid', 'lines.*.kind' => 'required|in:sabaq,seven,old', 'lines.*.para' => 'required|integer|between:1,30',
            'lines.*.from' => 'nullable|integer|between:1,700', 'lines.*.to' => 'nullable|integer|between:1,700', 'lines.*.sura' => 'nullable|integer|between:1,114', 'lines.*.ayah' => 'nullable|string|max:20', 'lines.*.mistakes' => 'nullable|integer|between:0,200', 'lines.*.stuck' => 'nullable|integer|between:0,200', 'lines.*.tajweed' => 'nullable|integer|between:0,200', 'lines.*.quality' => 'required|in:good,mid,weak', 'lines.*.note' => 'nullable|string|max:200', 'lines.*.gone' => 'nullable|boolean']);
        $pages = (array) (Tenant::institute()->setting('mushaf')['pages'] ?? []);
        foreach ($d['lines'] as $l) {
            $s = Reach::student(Student::need($l['student']));
            $most = (int) ($pages[$l['para'] - 1] ?? 20);
            [$from, $to] = [(int) ($l['from'] ?? 1), (int) ($l['to'] ?? $l['from'] ?? $most)];
            if ($from > $to || $to > $most) {
                throw new Refused('PAGES', "$s->name: {$l['para']} নম্বর পারায় ".Money::digits((string) $most).' পৃষ্ঠা আছে।', "Para {$l['para']} has $most pages.");
            }
            $r = Recite::byUuid($l['uuid']) ?? new Recite(['uuid' => $l['uuid']]);
            if ($l['gone'] ?? false) {
                $r->exists && $r->update(['kind' => 'gone']);

                continue;
            }
            $r->fill(['student_id' => $s->id, 'member_id' => Tenant::member()?->id, 'day' => $d['day'], 'kind' => $l['kind'], 'para' => $l['para'], 'mistakes' => $l['mistakes'] ?? 0, 'stuck' => $l['stuck'] ?? 0, 'tajweed' => $l['tajweed'] ?? 0, 'quality' => $l['quality'],
                'data' => array_filter(['from' => $from, 'to' => $to, 'sura' => $l['sura'] ?? null, 'ayah' => $l['ayah'] ?? null, 'note' => $l['note'] ?? null], fn ($v): bool => $v !== null)])->save();
        }

        return ['lines' => count($d['lines'])];
    }

    /** Who does not eat: meals of a day, true or false. */
    public function meals(array $d): array
    {
        $d = In::check($d, ['day' => 'required|date_format:Y-m-d', 'until' => 'nullable|date_format:Y-m-d', 'marks' => 'required|array|max:1000', 'marks.*' => 'array']);
        $keys = array_keys((array) Tenant::institute()->setting('meals'));
        $days = [];
        for ($x = CarbonImmutable::parse($d['day']); $x->format('Y-m-d') <= ($d['until'] ?? $d['day']) && count($days) < 62; $x = $x->addDay()) {
            $days[] = $x->format('Y-m-d');
        }
        foreach (Student::whereIn('uuid', array_keys($d['marks']))->get() as $s) {
            foreach ($days as $day) {
                $m = Meal::firstOrNew(['student_id' => $s->id, 'day' => $day], ['marks' => []]);
                $m->marks = array_replace($m->marks, array_map(boolval(...), array_intersect_key($d['marks'][$s->uuid], array_flip($keys))));
                $m->save();
            }
        }

        return ['ok' => true];
    }
}
