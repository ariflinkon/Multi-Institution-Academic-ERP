<?php

namespace App\Services\Acts;

use App\Exceptions\Refused;
use App\Models\Attempt;
use App\Models\Enrolment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Member;
use App\Models\Paper;
use App\Models\Record;
use App\Models\Result;
use App\Models\Student;
use App\Models\Subject;
use App\Services\Approvals;
use App\Services\Grader;
use App\Services\Notify;
use App\Support\Audits;
use App\Support\In;
use App\Support\Money;
use App\Support\Reach;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/** Exams, marks, results, and tests with choices on paper or online. */
class Exams
{
    public function save(array $d): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'name' => 'required|string|max:160', 'kind' => 'required|in:term,test,mcq,hifz,admission', 'session' => 'nullable|uuid', 'data' => 'required|array', 'data.grading' => 'required|array', 'data.grading.way' => 'required|in:gpa,percent,average,remark', 'data.grading.bands' => 'present|array|max:20', 'data.grading.pass' => 'nullable|numeric|between:0,100', 'data.groups' => 'required|array|min:1|max:60', 'data.groups.*' => 'uuid', 'data.from' => 'nullable|date_format:Y-m-d',
            'data.combine' => 'nullable|array|max:6', 'data.combine.*.exam' => 'required|uuid', 'data.combine.*.weight' => 'required|numeric|between:1,100', 'data.hide_place' => 'nullable|boolean', 'data.series' => 'nullable|string|max:80', 'data.seats' => 'nullable|array', 'data.parts' => 'nullable|array|max:10', 'data.attendance' => 'nullable|numeric|between:0,100', 'data.about' => 'nullable|string|max:500', 'papers' => 'nullable|boolean']);
        $e = Exam::byUuid($d['uuid']) ?? new Exam(['uuid' => $d['uuid']]);
        self::open($e);
        array_sum(array_column($d['data']['combine'] ?? [], 'weight')) <= 100 || throw new Refused('WEIGHT', 'গড়ের ভাগ মিলে ১০০-এর বেশি হতে পারে না।', 'The weights add up to more than 100.');
        $e->fill(['name' => $d['name'], 'kind' => $d['kind'], 'session' => $d['session'] ?? null, 'data' => $d['data'] + ($e->data ?? []), 'state' => $e->state ?? 'draft'])->save();
        // One paper for every subject of every group, ready to be filled in.
        if ($d['papers'] ?? false) {
            $parts = $d['data']['parts'] ?? [['id' => 'w', 'name' => 'লিখিত', 'full' => 100, 'pass' => 0]];
            foreach (Group::whereIn('uuid', $d['data']['groups'])->get() as $g) {
                foreach (Subject::where('group_id', $g->id)->where('is_active', true)->orderBy('sort')->get() as $s) {
                    Paper::where('exam_id', $e->id)->where('subject_id', $s->id)->exists() || Paper::create(['exam_id' => $e->id, 'group_id' => $g->id, 'subject_id' => $s->id, 'name' => $s->name, 'parts' => $parts, 'member_id' => $s->teacher_id]);
                }
            }
        }

        return ['exam' => $e->uuid];
    }

    private static function open(Exam $e): void
    {
        $e->state === 'published' && throw new Refused('LOCKED', 'ফল প্রকাশ হয়ে গেছে, তাই এটি লক। বদলাতে প্রধানের অনুমতি নিয়ে "প্রকাশিত নম্বর বদল" ব্যবহার করুন।', 'The results are published, so this is locked.');
    }

    public function paper(array $d): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'exam' => 'required|uuid', 'group' => 'nullable|uuid', 'subject' => 'nullable|uuid', 'name' => 'required|string|max:160', 'day' => 'nullable|date_format:Y-m-d', 'starts' => 'nullable|date_format:H:i', 'minutes' => 'nullable|integer|between:1,600', 'parts' => 'required|array|min:1|max:10', 'parts.*.id' => 'required|string|max:8', 'parts.*.name' => 'required|string|max:60', 'parts.*.full' => 'required|numeric|between:1,1000', 'parts.*.pass' => 'nullable|numeric|min:0', 'data' => 'nullable|array', 'data.room' => 'nullable|string|max:80', 'data.join' => 'nullable|string|max:80', 'data.optional' => 'nullable|boolean', 'gone' => 'nullable|boolean']);
        $e = Exam::need($d['exam']);
        self::open($e);
        $p = Paper::byUuid($d['uuid']) ?? new Paper(['uuid' => $d['uuid'], 'exam_id' => $e->id]);
        if ($d['gone'] ?? false) {
            $p->marks && throw new Refused('MARKS', 'এই বিষয়ে নম্বর দেওয়া আছে, তাই বাদ দেওয়া যায় না।', 'There are marks in this paper.');
            $p->exists && $p->update(['data' => ['gone' => true] + ($p->data ?? [])]);

            return ['ok' => true];
        }
        $p->fill(['group_id' => isset($d['group']) ? Group::need($d['group'])->id : null, 'subject_id' => isset($d['subject']) ? Subject::need($d['subject'])->id : null, 'name' => $d['name'], 'day' => $d['day'] ?? null, 'starts' => $d['starts'] ?? null, 'minutes' => $d['minutes'] ?? null, 'parts' => $d['parts'], 'data' => ($d['data'] ?? []) + ($p->data ?? [])])->save();

        return ['paper' => $p->uuid];
    }

    /** Marks cell by cell. The later one counts, and none can be above the full mark. */
    public function marks(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['paper' => 'required|uuid', 'marks' => 'required|array|max:600', 'marks.*.parts' => 'nullable|array|max:10', 'marks.*.absent' => 'nullable|boolean', 'marks.*.note' => 'nullable|string|max:300']);
        $p = Paper::with('exam', 'group')->where('uuid', $d['paper'])->firstOrFail();
        self::open($p->exam);
        $me = Tenant::member();
        $own = $me === null || $me->can('exams') || $p->member_id === $me->id || Subject::whereKey($p->subject_id)->value('teacher_id') === $me->id || $p->group?->teacher_id === $me->id;
        $own || Reach::no();
        $p->update(['marks' => self::join($p, $d['marks'], $at->getTimestamp()), 'member_id' => $p->member_id ?? $me?->id]);
        $p->exam->state === 'draft' && $p->exam->update(['state' => 'marking']);

        return ['ok' => true];
    }

    /** @param array<string, mixed> $new @return array<string, mixed> */
    private static function join(Paper $p, array $new, int $time): array
    {
        $full = array_column($p->parts, 'full', 'id');
        $marks = $p->marks ?? [];
        foreach ($new as $uuid => $m) {
            if (($marks[$uuid]['t'] ?? 0) > $time) {
                continue;
            }
            $parts = $marks[$uuid]['parts'] ?? [];
            foreach ($m['parts'] ?? [] as $id => $n) {
                if ($n === null || $n === '') {
                    unset($parts[$id]);

                    continue;
                }
                isset($full[$id]) && is_numeric($n) && $n >= 0 && $n <= $full[$id] || throw new Refused('MARK', 'নম্বর ০ থেকে '.Money::digits((string) ($full[$id] ?? 0)).'-এর মধ্যে হতে হবে।', 'The mark has to be between 0 and '.($full[$id] ?? 0).'.');
                $parts[$id] = round((float) $n, 2);
            }
            if ($parts === [] && ! ($m['absent'] ?? false) && blank($m['note'] ?? null)) {
                unset($marks[$uuid]);

                continue;
            }
            $marks[$uuid] = array_filter(['parts' => $parts, 'absent' => $m['absent'] ?? false, 'note' => $m['note'] ?? ($marks[$uuid]['note'] ?? null), 't' => $time], fn ($v): bool => $v !== null && $v !== false);
        }

        return $marks;
    }

    /** Results of one group; the app calls it group after group and shows how far it is. */
    public function calc(array $d): array
    {
        $d = In::check($d, ['exam' => 'required|uuid', 'group' => 'required|uuid']);
        $e = Exam::need($d['exam']);
        self::open($e);

        return ['made' => Grader::run($e, Group::need($d['group']))];
    }

    /** Words of the class teacher on the marksheet. */
    public function remark(array $d): array
    {
        $d = In::check($d, ['result' => 'required|uuid', 'remark' => 'nullable|string|max:300', 'behaviour' => 'nullable|string|max:60']);
        $r = Result::need($d['result']);
        self::open(Exam::find($r->exam_id));
        $r->update(['data' => ['remark' => $d['remark'] ?? null, 'behaviour' => $d['behaviour'] ?? null] + $r->data]);

        return ['ok' => true];
    }

    /** Now, or at a time that the minute job waits for. */
    public function publish(array $d): array
    {
        $d = In::check($d, ['exam' => 'required|uuid', 'at' => 'nullable|date', 'sure' => 'nullable|boolean']);
        $e = Exam::need($d['exam']);
        self::open($e);
        Result::where('exam_id', $e->id)->exists() || throw new Refused('NO_RESULTS', 'আগে ফল তৈরি করুন।', 'Work out the results first.');
        $left = Grader::missing($e);
        $left && ! ($d['sure'] ?? false) && throw new Refused('MISSING', Money::digits((string) count($left)).'টি বিষয়ে কিছু নম্বর বাকি। তবু প্রকাশ করবেন?', 'Some marks are missing. Publish anyway?', 422, ['ask' => true]);
        $at = isset($d['at']) ? CarbonImmutable::parse($d['at']) : null;
        if ($at?->isFuture()) {
            $e->update(['publish_at' => $at]);

            return ['at' => $at->toIso8601String()];
        }
        self::out($e);

        return ['published' => true];
    }

    public static function out(Exam $e): void
    {
        $e->update(['state' => 'published', 'publish_at' => null, 'published_at' => now()]);
        Audits::note('exam.publish', $e->uuid, ['name' => $e->name]);
        foreach (Result::with('student')->where('exam_id', $e->id)->lazyById(200) as $r) {
            $r->student && Notify::family($r->student, 'result', 'ফল প্রকাশ', ['exam' => $e->name, 'result' => self::short($r)], '/child/'.$r->student->uuid, "result:$e->uuid:{$r->student->uuid}");
        }
    }

    public static function short(Result $r): string
    {
        $n = fn (float $x): string => Money::digits(rtrim(rtrim(number_format($x, 2, '.', ''), '0'), '.'));

        return $r->gpa !== null ? 'GPA '.$n($r->gpa).", গ্রেড $r->grade।" : ($r->full > 0 ? 'মোট '.$n($r->total).'/'.$n($r->full).($r->grade ? ", $r->grade" : '').'।' : '');
    }

    /** A mark after publishing: only with the yes of the head and a reason. What stood there before is kept. */
    public function fix(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['paper' => 'required|uuid', 'enrolment' => 'required|uuid', 'parts' => 'required|array|max:10', 'reason' => 'required|string|min:5|max:300']);
        $p = Paper::with('exam', 'group')->where('uuid', $d['paper'])->firstOrFail();
        $p->exam->state === 'published' || throw new Refused('OPEN', 'ফল এখনো প্রকাশ হয়নি, নম্বর সরাসরি বদলানো যায়।', 'The results are not published yet.');
        $en = Enrolment::with('student')->where('uuid', $d['enrolment'])->firstOrFail();
        $before = $p->marks[$en->uuid]['parts'] ?? [];
        if ($wait = Approvals::pass('exam.fix', "{$en->student->name}, {$p->exam->name}, $p->name: প্রকাশিত নম্বর বদল", $d, $d['reason'])) {
            return $wait;
        }
        $p->update(['marks' => self::join($p, [$en->uuid => ['parts' => $d['parts']]], $at->getTimestamp())]);
        Grader::run($p->exam, $p->group);
        $r = Result::where('exam_id', $p->exam_id)->where('enrolment_id', $en->id)->first();
        $r?->update(['data' => ['fixed' => [...($r->data['fixed'] ?? []), ['paper' => $p->name, 'before' => $before, 'after' => $d['parts'], 'reason' => $d['reason'], 'on' => $at->format('Y-m-d'), 'by' => Tenant::member()?->name]]] + $r->data]);
        Audits::note('exam.fix', $p->uuid, ['student' => $en->student->uuid, 'before' => $before, 'after' => $d['parts'], 'reason' => $d['reason'], 'by' => Approvals::$by ?: [Tenant::member()?->id]]);
        Cache::forget("result:{$p->exam->uuid}:{$p->group->uuid}");

        return ['ok' => true];
    }

    /** Who sits where: rooms are filled row by row, and groups take turns so neighbours write different papers. */
    public function seats(array $d): array
    {
        $d = In::check($d, ['exam' => 'required|uuid', 'rooms' => 'required|array|min:1|max:60', 'rooms.*.name' => 'required|string|max:80', 'rooms.*.seats' => 'required|integer|between:1,1000']);
        $e = Exam::need($d['exam']);
        $lines = Group::whereIn('uuid', $e->data['groups'])->orderBy('sort')->get()->map(fn (Group $g) => Enrolment::where('group_id', $g->id)->where('state', 'active')->orderBy('roll')->pluck('uuid')->all())->filter()->values()->all();
        $all = [];
        while ($lines = array_values(array_filter($lines))) {
            foreach ($lines as $i => $l) {
                $all[] = array_shift($lines[$i]);
            }
        }
        array_sum(array_column($d['rooms'], 'seats')) >= count($all) || throw new Refused('SEATS', 'কক্ষে মোট আসন '.Money::digits((string) array_sum(array_column($d['rooms'], 'seats'))).', পরীক্ষার্থী '.Money::digits((string) count($all)).'।', 'There are fewer seats than students.');
        $seats = [];
        foreach ($d['rooms'] as $r) {
            for ($n = 1; $n <= $r['seats'] && $all; $n++) {
                $seats[array_shift($all)] = [$r['name'], $n];
            }
        }
        $e->update(['data' => ['seats' => $seats, 'rooms' => $d['rooms']] + $e->data]);

        return ['seats' => count($seats)];
    }

    // ------------------------------------------------------------------ choices: online and on OMR sheets

    /** The questions of a paper and their order in every set. The key stays on the server and with teachers. */
    public function mcq(array $d): array
    {
        $d = In::check($d, ['paper' => 'required|uuid', 'questions' => 'required|array|min:1|max:200', 'questions.*.q' => 'nullable|uuid', 'questions.*.key' => 'required|in:a,b,c,d', 'questions.*.chapter' => 'nullable|string|max:120', 'sets' => 'required|integer|between:1,4', 'each' => 'required|numeric|gt:0', 'minus' => 'nullable|numeric|min:0', 'online' => 'nullable|boolean', 'open' => 'nullable|date', 'shut' => 'nullable|date|after:open', 'minutes' => 'nullable|integer|between:1,600', 'groups' => 'nullable|array', 'groups.*' => 'uuid', 'shuffle' => 'nullable|boolean']);
        $p = Paper::with('exam')->where('uuid', $d['paper'])->firstOrFail();
        self::open($p->exam);
        Attempt::where('paper_id', $p->id)->exists() && array_column($p->data['questions'] ?? [], 'key') !== array_column($d['questions'], 'key') && count($p->data['questions'] ?? []) !== count($d['questions']) && throw new Refused('ATTEMPTS', 'উত্তর জমা পড়েছে, তাই প্রশ্নের সংখ্যা বদলানো যায় না। শুধু সঠিক উত্তর শুধরানো যায়।', 'There are answers already; only the key can be put right.');
        $n = count($d['questions']);
        $sets = [];
        foreach (array_slice(['ক', 'খ', 'গ', 'ঘ'], 0, $d['sets']) as $i => $set) {
            // An order that was printed is never made again; only the right letters are put in anew.
            $old = $p->data['sets'][$set] ?? null;
            $order = $old && count($old) === $n ? array_column($old, 0) : range(1, $n);
            if (! ($old && count($old) === $n) && $i > 0) {
                mt_srand(crc32($p->uuid.$set));
                for ($k = $n - 1; $k > 0; $k--) {
                    $j = mt_rand(0, $k);
                    [$order[$k], $order[$j]] = [$order[$j], $order[$k]];
                }
                mt_srand();
            }
            $sets[$set] = array_map(fn (int $q): array => [$q, $d['questions'][$q - 1]['key']], $order);
        }
        $full = $n * $d['each'];
        $p->update(['parts' => [['id' => 'm', 'name' => 'MCQ', 'full' => $full, 'pass' => $p->parts[0]['pass'] ?? 0]], 'minutes' => $d['minutes'] ?? $p->minutes,
            'data' => array_intersect_key($d, array_flip(['questions', 'each', 'minus', 'online', 'open', 'shut', 'groups', 'shuffle'])) + ['sets' => $sets] + ($p->data ?? [])]);
        // A key that was wrong: everybody is counted again.
        Attempt::where('paper_id', $p->id)->where('state', 'done')->get()->each(fn (Attempt $a) => Grader::attempt($a));

        return ['sets' => array_keys($sets)];
    }

    /** One sheet the phone has read. What it was not sure of waits for a teacher; nothing is decided here. */
    public function sheet(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'paper' => 'required|uuid', 'student' => 'nullable|uuid', 'roll' => 'nullable|string|max:12', 'set' => 'nullable|string|max:4', 'answers' => 'present|array|max:200', 'doubts' => 'nullable|array|max:200', 'file' => 'nullable|uuid', 'over' => 'nullable|boolean']);
        $p = Paper::with('exam')->where('uuid', $d['paper'])->firstOrFail();
        self::open($p->exam);
        $s = isset($d['student']) ? Student::need($d['student']) : null;
        if ($s === null || ! isset($p->data['sets'][$d['set'] ?? '']) || ($d['doubts'] ?? [])) {
            throw new Refused('DOUBT', 'রোল, সেট বা কিছু দাগ নিশ্চিত নয়। শিটের ছবি দেখে ঠিক করে দিন।', 'The roll, the set or some marks are not certain. Please look at the sheet.');
        }
        $old = Attempt::where('paper_id', $p->id)->where('student_id', $s->id)->first();
        if ($old && $old->uuid !== $d['uuid'] && ! ($d['over'] ?? false)) {
            throw new Refused('THERE', "$s->name-এর একটি শিট আগেই দেখা হয়েছে। নতুনটি দিয়ে বদলাবেন?", 'A sheet of this student was read already. Replace it?', 422, ['ask' => true]);
        }
        $a = $old ?? new Attempt(['uuid' => $d['uuid'], 'paper_id' => $p->id, 'student_id' => $s->id]);
        $a->fill(['source' => 'omr', 'answers' => self::letters($d['answers']), 'state' => 'done', 'ended_at' => $at, 'data' => ['set' => $d['set'], 'file' => $d['file'] ?? null, 'by' => Tenant::member()?->uuid]])->save();
        Grader::attempt($a);

        return ['score' => $a->score, 'right' => $a->data['right'], 'wrong' => $a->data['wrong'], 'empty' => $a->data['empty']];
    }

    /** @param array<int|string, mixed> $answers @return array<int, string> */
    private static function letters(array $answers): array
    {
        return array_filter(array_map(fn ($a): ?string => is_string($a) && in_array($a, ['a', 'b', 'c', 'd'], true) ? $a : null, $answers));
    }

    // ---------- the student's own test

    /** Which paper this student may sit. */
    public static function mine(Paper $p, Student $s): bool
    {
        $groups = array_filter([$p->group_id, ...Group::whereIn('uuid', $p->data['groups'] ?? [])->pluck('id')]);

        return ($p->data['online'] ?? false) && Enrolment::where('student_id', $s->id)->where('state', 'active')->whereIn('group_id', $groups)->exists();
    }

    public function start(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'paper' => 'required|uuid', 'student' => 'required|uuid']);
        $s = Reach::student(Student::need($d['student']));
        $p = Paper::with('exam')->where('uuid', $d['paper'])->firstOrFail();
        self::mine($p, $s) && $p->exam->state !== 'published' || Reach::no();
        $now = now();
        isset($p->data['open']) && $now->lt($p->data['open']) && throw new Refused('EARLY', 'পরীক্ষা এখনো শুরু হয়নি।', 'The test has not started yet.');
        isset($p->data['shut']) && $now->gt($p->data['shut']) && throw new Refused('LATE', 'পরীক্ষার সময় শেষ।', 'The time for this test is over.');
        $a = Attempt::where('paper_id', $p->id)->where('student_id', $s->id)->first();
        $a?->state === 'done' && throw new Refused('DONE', 'আপনি এই পরীক্ষা দিয়ে ফেলেছেন।', 'You have done this test already.');
        $a ??= Attempt::create(['uuid' => $d['uuid'], 'paper_id' => $p->id, 'student_id' => $s->id, 'source' => 'online', 'answers' => [], 'state' => 'open', 'started_at' => $now, 'data' => ['set' => array_key_first($p->data['sets'])]]);
        $ends = $p->minutes ? $a->started_at->copy()->addMinutes($p->minutes) : null;
        isset($p->data['shut']) && ($ends === null || $ends->gt($p->data['shut'])) && $ends = \Illuminate\Support\Carbon::parse($p->data['shut']);
        $order = array_column($p->data['sets'][$a->data['set']], 0);
        if ($p->data['shuffle'] ?? false) {
            usort($order, fn (int $x, int $y): int => crc32("$a->uuid:$x") <=> crc32("$a->uuid:$y"));
        }
        $texts = Record::where('kind', 'question')->whereIn('uuid', array_filter(array_column($p->data['questions'], 'q')))->get()->keyBy('uuid');

        // The right answers are not sent with the questions.
        return ['attempt' => $a->uuid, 'ends' => $ends?->toIso8601String(), 'answers' => $a->answers, 'name' => $p->name, 'each' => $p->data['each'], 'minus' => $p->data['minus'] ?? 0, 'questions' => array_map(function (int $n) use ($p, $texts): array {
            $q = $texts->get($p->data['questions'][$n - 1]['q'] ?? '');

            return ['n' => $n, 'text' => $q?->data['text'] ?? "প্রশ্ন $n"] + array_map(fn ($k) => $q?->data[$k] ?? null, ['a' => 'a', 'b' => 'b', 'c' => 'c', 'd' => 'd']);
        }, $order)];
    }

    /** Answers stay on the phone while there is no internet and come when there is. Those made after the end do not count. */
    public function finish(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['attempt' => 'required|uuid', 'answers' => 'present|array|max:200', 'done' => 'required|boolean']);
        $a = Attempt::with('paper')->where('uuid', $d['attempt'])->firstOrFail();
        $s = Student::findOrFail($a->student_id);
        Reach::student($s);
        $a->state === 'done' && throw new Refused('DONE', 'এই পরীক্ষা জমা হয়ে গেছে।', 'This test was handed in.');
        $ends = $a->paper->minutes ? $a->started_at->copy()->addMinutes($a->paper->minutes + 1) : null;
        // The moment the phone wrote them counts, but not one before the start, and at most an hour of silence is believed.
        $late = $ends && ($at->gt($ends) || now()->gt($ends->copy()->addHour()));
        // Set 1 has the questions in their own order, so the number of a question is its place.
        $late || $a->answers = self::letters($d['answers']);
        $a->ended_at = $at;
        $a->save();
        if ($d['done'] || $late) {
            Grader::attempt($a);

            return ['done' => true, 'late' => (bool) $late] + self::solved($a->fresh('paper'));
        }

        return ['done' => false];
    }

    /** The test with the right answers and why. Shown when nobody can sit it any more, or right away for a test without an end. @return array<string, mixed> */
    public static function solved(Attempt $a): array
    {
        $p = $a->paper;
        $all = ['score' => $a->score, 'full' => $p->parts[0]['full'], 'right' => $a->data['right'] ?? 0, 'wrong' => $a->data['wrong'] ?? 0, 'empty' => $a->data['empty'] ?? 0];
        if (isset($p->data['shut']) && now()->lt($p->data['shut'])) {
            return $all + ['wait' => $p->data['shut']];
        }
        $texts = Record::where('kind', 'question')->whereIn('uuid', array_filter(array_column($p->data['questions'], 'q')))->get()->keyBy('uuid');

        return $all + ['solution' => array_map(function (array $q, int $i) use ($a, $texts): array {
            $t = $texts->get($q['q'] ?? '')?->data ?? [];

            return ['n' => $i + 1, 'text' => $t['text'] ?? null, 'a' => $t['a'] ?? null, 'b' => $t['b'] ?? null, 'c' => $t['c'] ?? null, 'd' => $t['d'] ?? null, 'key' => $q['key'], 'mine' => $a->data['detail'][$i + 1]['a'] ?? null, 'why' => $t['explain'] ?? null];
        }, $p->data['questions'], array_keys($p->data['questions']))];
    }
}
