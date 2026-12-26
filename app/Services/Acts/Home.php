<?php

namespace App\Services\Acts;

use App\Exceptions\Refused;
use App\Models\Group;
use App\Models\Lesson;
use App\Models\Record;
use App\Models\Seen;
use App\Models\Student;
use App\Services\Doors;
use App\Services\Notify;
use App\Support\Audits;
use App\Support\Fields;
use App\Support\In;
use App\Support\Kinds;
use App\Support\Money;
use App\Support\Reach;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;

/** What guardians and students may write. Each time the child is checked on the server. */
class Home
{
    /** What a student may write without the guardian. */
    private const STUDENT = ['handin', 'target'];

    /** A line of a register that guardians may write in: an absence, a payment that was sent, somebody who may pick up the child. */
    public function record(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'kind' => 'required|string|max:20', 'data' => 'required|array']);
        $kind = $d['kind'];
        $me = Tenant::member();
        in_array($kind, Kinds::names(), true) && Kinds::is($kind) && Kinds::guardian($kind) === 'write' && ($me->role === 'guardian' || in_array($kind, self::STUDENT, true)) || Reach::no();
        // A medicine or an outing starts with the staff there; the guardian says yes (consent).
        Record::byUuid($d['uuid']) && throw new Refused('THERE', 'এটি আগেই পাঠানো হয়েছে।', 'This was sent already.');
        $data = Fields::clean($kind, $d['data']);
        $s = Reach::student(Student::need($data['student'] ?? null));
        if ($kind === 'booking') {
            unset($data['came'], $data['note']);
            $meeting = Record::byUuid($data['meeting']);
            $meeting->data['day'] >= today()->format('Y-m-d') || throw new Refused('OVER', 'এই সভা হয়ে গেছে।', 'This meeting is over.');
            Record::where('kind', 'booking')->where('is_active', true)->get()->contains(fn (Record $r): bool => $r->data['meeting'] === $data['meeting'] && $r->data['member'] === $data['member'] && $r->data['time'] === $data['time']) && throw new Refused('TAKEN', 'এই সময়টি আরেকজন নিয়ে নিয়েছেন।', 'Somebody else has this time.');
        }
        if ($kind === 'handin') {
            unset($data['remark'], $data['stars']);
            $l = Lesson::need($data['lesson']);
            in_array($l->group_id, Reach::groups($me), true) || Reach::no();
        }
        if ($kind === 'medicine') {
            unset($data['given']);
        }
        if ($kind === 'outing') {
            unset($data['back']);
        }
        // What the guardian asks for carries the yes of the guardian already.
        $state = in_array($kind, ['medicine', 'outing'], true) ? 'yes' : (array_key_first(Kinds::STATES[$kind] ?? []) ?? null);
        $r = Record::create(['uuid' => $d['uuid'], 'kind' => $kind, 'student_id' => $s->id, 'branch_id' => $s->branch_id, 'group_id' => isset($data['group']) ? Group::need($data['group'])->id : null, 'day' => substr($data['from'] ?? $data['out'] ?? $at->format('Y-m-d'), 0, 10), 'state' => $state, 'member_id' => $me->id, 'data' => $data + ($state === 'yes' ? ['yes_by' => $me->name, 'yes_at' => $at->format('Y-m-d H:i')] : [])]);
        [$title, $right, $link] = match ($kind) {
            'claim' => ['টাকা জমার তথ্য এসেছে', 'fees', '/records/claim'], 'leave' => ['ছুটির আবেদন', 'students', '/records/leave'], 'pickup' => ['নেওয়ার নতুন মানুষ', 'gate', '/records/pickup'],
            'extraask' => ['অতিরিক্ত ক্লাসের আবেদন', 'students', '/records/extraask'], 'medicine' => ['ওষুধের অনুমতি', 'gate', '/records/medicine'], 'outing' => ['বের হওয়ার আবেদন', 'hostel', '/records/outing'], default => [null, null, null],
        };
        $title && Notify::staff('ask', $title, $s->name.($kind === 'claim' ? ', '.Money::taka((int) $data['amount']).', '.$data['method'] : ''), $link, "home:$r->uuid", $right);

        return ['record' => $r->uuid, 'state' => $r->state];
    }

    /** Yes or no to something the institute asks: a medicine, an outing, a sponsor, knowing about an accident. */
    public function consent(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['record' => 'nullable|uuid', 'student' => 'nullable|uuid', 'what' => 'nullable|in:photo,result,login,sponsor', 'yes' => 'required|boolean']);
        $me = Tenant::member();
        if (isset($d['what'])) {
            $s = Reach::student(Student::need($d['student'] ?? null));
            $d['what'] === 'login' && $d['yes'] && ! Tenant::institute()->setting('student_login') && throw new Refused('OFF', 'এই প্রতিষ্ঠানে শিক্ষার্থীর নিজের লগইন বন্ধ আছে।', 'Logins of students are switched off here.');
            // A grown-up decides alone, and nobody else for them.
            $me->role === 'guardian' && ! Notify::adult($s) || ($me->role === 'student' && Notify::adult($s)) || throw new Refused('WHO', 'এই সম্মতি ১৮ বছরের কম হলে অভিভাবক, নইলে শিক্ষার্থী নিজে দেবে।', 'Under 18 the guardian decides, after that the student.', 403);

            return app(People::class)->consent(['student' => $s->uuid, 'what' => $d['what'], 'yes' => $d['yes'], 'by' => $me->name.' (অ্যাপ থেকে)']);
        }
        $me->role === 'guardian' || Reach::no();
        $r = Record::need($d['record'] ?? null);
        Reach::student(Student::findOrFail($r->student_id));
        $state = match ($r->kind) {
            'medicine', 'outing' => $r->state === 'waiting' ? ($d['yes'] ? 'yes' : ($r->kind === 'outing' ? 'no' : 'done')) : $r->state,
            'accident' => 'seen',
            default => Reach::no(),
        };
        $r->update(['state' => $state, 'data' => ['yes_by' => $me->name, 'yes_at' => $at->format('Y-m-d H:i')] + $r->data]);

        return ['state' => $state];
    }

    /** Proof that a guardian saw a notice or a diary, and the answers to a survey. */
    public function seen(array $d): array
    {
        $d = In::check($d, ['subjects' => 'required|array|min:1|max:100', 'subjects.*' => 'uuid', 'answers' => 'nullable|array|max:40', 'answers.*' => 'nullable|string|max:1000']);
        $me = Tenant::member();
        foreach ($d['subjects'] as $u) {
            $s = Seen::firstOrNew(['subject' => $u, 'member_id' => $me->id]);
            isset($d['answers']) && $s->data = $d['answers'];
            $s->save();
        }

        return ['ok' => true];
    }

    /** Somebody else comes today: a PIN that works once and only until tonight. */
    public function pickupPin(array $d, CarbonImmutable $at): array
    {
        $s = Reach::student(Student::need($d['student'] ?? null));
        Tenant::member()->role === 'guardian' || Reach::no();
        $pin = substr(Doors::newPin(), 0, 6);
        $s->update(['data' => ['pickup_pin' => ['pin' => Hash::make($pin), 'until' => now()->endOfDay()->toIso8601String()]] + ($s->data ?? [])]);
        Audits::note('pickup.pin', $s->uuid);

        return ['pin' => $pin, 'until' => now()->endOfDay()->toIso8601String()];
    }
}
