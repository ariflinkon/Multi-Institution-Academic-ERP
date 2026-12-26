<?php

namespace App\Services\Acts;

use App\Exceptions\Refused;
use App\Models\Branch;
use App\Models\Charge;
use App\Models\Enrolment;
use App\Models\Exam;
use App\Models\Family;
use App\Models\Group;
use App\Models\Login;
use App\Models\Member;
use App\Models\Record;
use App\Models\Result;
use App\Models\Student;
use App\Models\Subject;
use App\Services\Approvals;
use App\Services\Billing;
use App\Services\Book;
use App\Services\Doors;
use App\Support\Audits;
use App\Support\Counter;
use App\Support\In;
use App\Support\Modules;
use App\Support\Money;
use App\Support\Phone;
use App\Support\Platform;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Students, families, staff, groups, and who is in which group. */
class People
{
    // ------------------------------------------------------------------ students

    private const STUDENT = [
        'uuid' => 'required|uuid', 'name' => 'required|string|max:120', 'name_en' => 'nullable|string|max:120', 'gender' => 'nullable|in:m,f', 'born_on' => 'nullable|date_format:Y-m-d|before:today', 'photo' => 'nullable|uuid', 'code' => 'nullable|string|max:24',
        'family' => 'nullable|uuid', 'guardian' => 'nullable|string|max:120', 'phone' => 'nullable|string|max:20', 'address' => 'nullable|string|max:300', 'father' => 'nullable|string|max:120', 'mother' => 'nullable|string|max:120', 'emergency' => 'nullable|string|max:20',
        'data' => 'nullable|array', 'data.blood' => 'nullable|string|max:5', 'data.allergy' => 'nullable|string|max:300', 'data.illness' => 'nullable|string|max:300', 'data.before' => 'nullable|string|max:200', 'data.religion' => 'nullable|string|max:30', 'data.board_roll' => 'nullable|string|max:40', 'data.board_reg' => 'nullable|string|max:40', 'data.house' => 'nullable|string|max:40', 'data.own_phone' => 'nullable|string|max:20', 'data.note' => 'nullable|string|max:500', 'data.hifz' => 'nullable|array', 'data.wing' => 'nullable|string|max:40',
        'birth_no' => 'nullable|string|max:40', 'nid' => 'nullable|string|max:40',
    ];

    public function student(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, self::STUDENT + ['joins' => 'nullable|array|max:12', 'applicant' => 'nullable|uuid', 'lead' => 'nullable|uuid', 'state' => 'nullable|in:active,gone']);
        $s = Student::byUuid($d['uuid']) ?? new Student(['uuid' => $d['uuid']]);
        if (! $s->exists) {
            self::room('max_students', Student::where('state', 'active')->count());
        }
        $family = $this->family($s, $d);
        $code = $d['code'] ?? $s->code ?? self::code();
        Student::where('code', $code)->where('uuid', '!=', $d['uuid'])->exists() && throw new Refused('CODE', "আইডি $code আরেকজনের আছে।", 'Somebody else has this number.');
        $s->fill(['branch_id' => $s->branch_id ?? Tenant::branch()->id, 'family_id' => $family->id, 'code' => strtoupper($code), 'name' => trim($d['name']), 'name_en' => $d['name_en'] ?? null, 'gender' => $d['gender'] ?? null, 'born_on' => $d['born_on'] ?? null, 'photo' => $d['photo'] ?? $s->photo, 'data' => array_filter(($d['data'] ?? []) + ($s->data ?? []), fn ($v): bool => $v !== null && $v !== '')]);
        isset($d['state']) && $s->state = $d['state'];
        self::seal($s, $d);
        $s->save();
        foreach ($d['joins'] ?? [] as $join) {
            $this->join(['student' => $s->uuid] + $join, $at);
        }
        foreach (['applicant' => 'accepted', 'lead' => 'in'] as $kind => $state) {
            isset($d[$kind]) && Record::where('kind', $kind)->where('uuid', $d[$kind])->firstOrFail()->update(['state' => $state, 'student_id' => $s->id]);
        }

        return ['student' => $s->uuid, 'code' => $s->code, 'family' => $family->uuid];
    }

    /** Brothers and sisters share a family. The same guardian's number finds it. @param array<string, mixed> $d */
    private function family(Student $s, array $d): Family
    {
        $phone = Phone::clean($d['phone'] ?? null);
        if (filled($d['phone'] ?? null) && $phone === null) {
            throw new Refused('PHONE', 'অভিভাবকের মোবাইল নম্বর ১১ সংখ্যার হতে হবে।', 'The mobile number of the guardian needs 11 digits.');
        }
        $f = isset($d['family']) ? Family::need($d['family']) : ($s->exists ? Family::find($s->family_id) : ($phone ? Family::where('phone', $phone)->first() : null)) ?? new Family;
        $f->fill(['name' => $d['guardian'] ?? $f->name ?? $d['father'] ?? $d['mother'] ?? $d['name'], 'phone' => $phone ?? $f->phone, 'address' => $d['address'] ?? $f->address, 'data' => array_filter(array_intersect_key($d, array_flip(['father', 'mother', 'emergency'])) + ($f->data ?? []))])->save();
        // The door to the app of the guardian. It opens only after a first PIN was made for it (pins.make).
        if ($f->phone !== null) {
            $m = Member::where('role', 'guardian')->where('family_id', $f->id)->orderBy('id')->first() ?? new Member(['role' => 'guardian', 'family_id' => $f->id, 'branch_id' => Tenant::branch()->id]);
            $m->phone !== null && $m->phone !== $f->phone && $m->forceFill(['pin' => null, 'pin_first' => true]);
            $m->fill(['name' => $f->name, 'phone' => $f->phone])->save();
        }

        return $f;
    }

    /** Numbers of birth certificates and identity cards are kept locked, and whoever opens them is written down (App\Http\Controllers\Api). */
    private static function seal(Student|Member $x, array $d): void
    {
        $old = $x->sealed ? json_decode(Crypt::decryptString($x->sealed), true) : [];
        $new = array_filter(array_intersect_key($d, ['birth_no' => 1, 'nid' => 1]), fn ($v): bool => $v !== null && $v !== '') + $old;
        $new !== $old && $x->sealed = Crypt::encryptString(json_encode($new));
    }

    private static function code(): string
    {
        do {
            $code = today()->format('y').str_pad((string) Counter::next('student:'.today()->format('y')), 4, '0', STR_PAD_LEFT);
        } while (Student::where('code', $code)->exists());

        return $code;
    }

    private static function room(string $what, int $have): void
    {
        $most = Tenant::institute()->allows($what);
        $most === null || $have < $most || throw new Refused('PACKAGE_FULL', 'আপনার প্যাকেজের সীমা '.Money::digits((string) $most).'। আরও যোগ করতে প্যাকেজ বাড়ান।', "Your package allows $most. Choose a bigger one to add more.", 402);
    }

    /** Rows of a sheet. Rows that cannot be used come back with the reason; the others are written. */
    public function import(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['rows' => 'required|array|min:1|max:200', 'group' => 'nullable|uuid']);
        $bad = [];
        $made = 0;
        $groups = Group::where('state', 'active')->get();
        foreach ($d['rows'] as $n => $r) {
            try {
                filled($r['name'] ?? null) || throw new Refused('NAME', 'নাম নেই', 'No name');
                filled($r['phone'] ?? null) && Phone::clean($r['phone']) === null && throw new Refused('PHONE', 'মোবাইল নম্বর ১১ সংখ্যার নয়', 'The mobile number does not have 11 digits');
                $name = fn (Group $g): string => mb_strtolower(preg_replace('/\s+/u', '', $g->name.$g->section));
                $g = isset($d['group']) ? $groups->firstWhere('uuid', $d['group']) : $groups->first(fn (Group $g): bool => $name($g) === mb_strtolower(preg_replace('/\s+/u', '', ($r['group'] ?? '').($r['section'] ?? ''))));
                filled($r['group'] ?? null) && $g === null && throw new Refused('GROUP', "\"{$r['group']}\" নামে কিছু পাওয়া যায়নি", 'There is no such group');
                $born = null;
                if (filled($r['born_on'] ?? null)) {
                    $born = self::day((string) $r['born_on']) ?? throw new Refused('DAY', 'জন্ম তারিখ বোঝা যায়নি', 'The date of birth is not clear');
                }
                $phone = Phone::clean($r['phone'] ?? null);
                if ($phone && Student::where('name', trim($r['name']))->whereIn('family_id', Family::where('phone', $phone)->select('id'))->exists()) {
                    throw new Refused('THERE', 'এই নাম ও মোবাইল আগেই আছে', 'This name with this number is there already');
                }
                $s = $this->student(array_filter(['uuid' => (string) Str::uuid(), 'name' => mb_substr((string) $r['name'], 0, 120), 'name_en' => $r['name_en'] ?? null, 'gender' => self::gender($r['gender'] ?? null), 'born_on' => $born, 'code' => $r['code'] ?? null, 'guardian' => $r['guardian'] ?? null, 'father' => $r['father'] ?? null, 'mother' => $r['mother'] ?? null, 'phone' => $phone, 'address' => $r['address'] ?? null, 'data' => array_filter(['blood' => $r['blood'] ?? null])], fn ($v): bool => $v !== null && $v !== ''), $at);
                if ($g) {
                    // Who came long ago is not asked for an admission fee again.
                    $this->join(['student' => $s['student'], 'group' => $g->uuid, 'roll' => is_numeric($r['roll'] ?? null) ? (int) $r['roll'] : null, 'quiet' => true], $at);
                }
                $due = (int) round((float) strtr((string) ($r['due'] ?? 0), array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)) + [',' => '']) * 100);
                if ($due > 0 && ($e = Enrolment::where('student_id', Student::need($s['student'])->id)->first())) {
                    Billing::charge($e, 'other', 'before', 'আগের বাকি', $due, today()->format('Y-m-d'), [], 0);
                }
                $made++;
            } catch (Refused $e) {
                $bad[] = ['row' => $r['_row'] ?? $n + 1, 'name' => $r['name'] ?? '', 'bn' => $e->bn, 'en' => $e->en];
                if ($e->reason === 'PACKAGE_FULL') {
                    break;
                }
            } catch (ValidationException $e) {
                $bad[] = ['row' => $r['_row'] ?? $n + 1, 'name' => $r['name'] ?? '', 'bn' => 'কিছু ঘরের লেখা ঠিক নয়: '.implode(', ', array_keys($e->errors())), 'en' => implode(' ', $e->validator->errors()->all())];
            }
        }

        return ['made' => $made, 'bad' => $bad];
    }

    private static function gender(mixed $x): ?string
    {
        return match (true) {
            in_array(mb_strtolower((string) $x), ['m', 'male', 'boy', 'ছেলে', 'পুরুষ', 'ছাত্র'], true) => 'm',
            in_array(mb_strtolower((string) $x), ['f', 'female', 'girl', 'মেয়ে', 'মেয়ে', 'মহিলা', 'ছাত্রী'], true) => 'f',
            default => null,
        };
    }

    /** 2015-03-09, 9/3/2015 or the number Excel keeps a day as. */
    private static function day(string $x): ?string
    {
        $x = strtr(trim($x), array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)));
        if (preg_match('/^\d{5}(\.\d+)?$/', $x)) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $x)->format('Y-m-d');
        }
        if (preg_match('#^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})#', $x, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
        }

        return preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$#', $x, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
    }

    /** Written consent: a picture or a result on the website, or a sign-in of the student's own. Under 18 the guardian gives it. */
    public function consent(array $d): array
    {
        $d = In::check($d, ['student' => 'required|uuid', 'what' => 'required|in:photo,result,login,sponsor', 'yes' => 'required|boolean', 'by' => 'required_if:yes,true|nullable|string|max:120', 'file' => 'nullable|uuid']);
        $s = Student::need($d['student']);
        if ($d['what'] === 'login' && $d['yes'] && Tenant::institute()->families() === ['kg']) {
            throw new Refused('NO_LOGIN', 'কিন্ডারগার্টেনে শিশুর নিজের লগইন নেই।', 'Children in a kindergarten do not sign in.');
        }
        $all = $s->consents ?? [];
        $all[$d['what']] = $d['yes'] ? ['by' => $d['by'], 'on' => today()->format('Y-m-d'), 'file' => $d['file'] ?? null, 'kept_by' => Tenant::member()?->name] : null;
        $s->update(['consents' => array_filter($all)]);
        if ($d['what'] === 'login') {
            $m = Member::where('role', 'student')->where('student_id', $s->id)->first();
            if ($d['yes']) {
                $m ??= new Member(['role' => 'student', 'student_id' => $s->id, 'branch_id' => $s->branch_id]);
                $m->fill(['name' => $s->name, 'phone' => Phone::clean($s->data['own_phone'] ?? null), 'is_active' => true])->save();
            } elseif ($m) {
                $m->update(['is_active' => false]);
                Login::where('member_id', $m->id)->delete();
            }
        }
        Audits::note('student.consent', $s->uuid, ['what' => $d['what'], 'yes' => $d['yes'], 'by' => $d['by'] ?? null]);

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ groups

    public function group(array $d): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'kind' => 'required|in:class,jamat,hifz,batch,extra', 'name' => 'required|string|max:120', 'section' => 'nullable|string|max:40', 'shift' => 'nullable|string|max:40', 'stream' => 'nullable|string|max:60', 'session' => 'nullable|uuid', 'course' => 'nullable|uuid', 'teacher' => 'nullable|uuid', 'room' => 'nullable|uuid', 'seats' => 'nullable|integer|between:1,2000', 'starts_on' => 'nullable|date_format:Y-m-d', 'ends_on' => 'nullable|date_format:Y-m-d|after_or_equal:starts_on', 'state' => 'nullable|in:active,closed', 'sort' => 'nullable|integer',
            'fees' => 'nullable|array|max:20', 'fees.*.head' => 'required|string|max:40', 'fees.*.amount' => 'required|integer|min:0', 'fees.*.every' => 'required|in:month,once,course', 'times' => 'nullable|array|max:21', 'times.*.day' => 'required|integer|between:0,6', 'times.*.from' => 'required|date_format:H:i', 'times.*.to' => 'required|date_format:H:i|after:times.*.from', 'times.*.room' => 'nullable|uuid', 'times.*.teacher' => 'nullable|uuid', 'data' => 'nullable|array', 'subjects' => 'nullable|array|max:40', 'sure' => 'nullable|boolean']);
        $families = Tenant::institute()->families();
        $fits = match ($d['kind']) {
            'batch' => in_array('coaching', $families, true), 'class' => array_intersect(['kg', 'school', 'madrasa'], $families) !== [], 'extra' => Modules::has('extra'), default => in_array('madrasa', $families, true),
        };
        $fits || throw new Refused('KIND', 'এই ধরনের দল আপনার প্রতিষ্ঠানে নেই।', 'Your kind of institute does not have this.');
        $g = Group::byUuid($d['uuid']) ?? new Group(['uuid' => $d['uuid'], 'branch_id' => Tenant::branch()->id]);
        if ($d['kind'] === 'extra') {
            $this->extra($d, $g);
        }
        if (($d['times'] ?? []) && ! ($d['sure'] ?? false)) {
            foreach ($d['times'] as $t) {
                $hit = Clash::with($t['day'], $t['from'], $t['to'], $t['room'] ?? $d['room'] ?? null, $t['teacher'] ?? $d['teacher'] ?? null, $d['uuid'], $d['starts_on'] ?? null, $d['ends_on'] ?? null);
                $hit && throw new Refused('CLASH', $hit['bn'], $hit['en'], 422, ['ask' => true]);
            }
        }
        // What the fees were before stays readable; bills that are written keep their price.
        if ($g->exists && $g->fees !== null && ($d['fees'] ?? null) !== null && $g->fees != $d['fees']) {
            Audits::note('group.fees', $g->uuid, ['before' => $g->fees, 'after' => $d['fees']]);
        }
        $g->fill(array_intersect_key($d, array_flip(['kind', 'name', 'section', 'shift', 'stream', 'session', 'course', 'room', 'seats', 'starts_on', 'ends_on', 'state', 'sort', 'fees', 'times', 'data'])) + ['teacher_id' => isset($d['teacher']) ? Member::need($d['teacher'])->id : ($g->exists && ! array_key_exists('teacher', $d) ? $g->teacher_id : null)])->save();
        foreach ($d['subjects'] ?? [] as $n => $s) {
            $this->subject($s + ['group' => $g->uuid, 'sort' => $n]);
        }

        return ['group' => $g->uuid];
    }

    /** More classes inside a school have limits from outside. All numbers come from the admin. @param array<string, mixed> $d */
    private function extra(array &$d, Group $g): void
    {
        $area = Tenant::institute()->setting('area');
        $most = (int) Platform::rule('extra_most');
        $fee = (int) Platform::rule("extra_$area") * 100;
        $d['seats'] = min($d['seats'] ?? $most, $most);
        foreach ($d['fees'] ?? [] as $f) {
            $f['amount'] <= $fee || throw new Refused('EXTRA_FEE', 'অতিরিক্ত ক্লাসের ফি প্রতি বিষয়ে মাসে সর্বোচ্চ '.Money::taka($fee).' (আপনার এলাকার নিয়ম)।', 'The fee is above the limit of your area.');
        }
        $d['data'] = ['classes' => max((int) ($d['data']['classes'] ?? 0), (int) Platform::rule('extra_classes')), 'teacher_part' => (int) Platform::rule('extra_teacher')] + ($d['data'] ?? []) + ($g->data ?? []);
    }

    public function subject(array $d): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'group' => 'required|uuid', 'name' => 'required|string|max:120', 'teacher' => 'nullable|uuid', 'sort' => 'nullable|integer', 'is_active' => 'nullable|boolean', 'data' => 'nullable|array', 'data.optional' => 'nullable|boolean', 'data.pages' => 'nullable|integer|min:0', 'data.code' => 'nullable|string|max:20', 'data.arabic' => 'nullable|string|max:120']);
        $s = Subject::byUuid($d['uuid']) ?? new Subject(['uuid' => $d['uuid']]);
        $s->fill(['group_id' => Group::need($d['group'])->id, 'name' => $d['name'], 'teacher_id' => isset($d['teacher']) ? Member::need($d['teacher'])->id : null, 'sort' => $d['sort'] ?? $s->sort ?? 0, 'is_active' => $d['is_active'] ?? true, 'data' => $d['data'] ?? $s->data])->save();

        return ['subject' => $s->uuid];
    }

    // ------------------------------------------------------------------ who is where

    /** Into a class, jamat or batch. A full batch puts them on the waiting list instead. */
    public function join(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'nullable|uuid', 'student' => 'required|uuid', 'group' => 'required|uuid', 'roll' => 'nullable|integer|min:1', 'joined_on' => 'nullable|date_format:Y-m-d', 'fee' => 'nullable|array', 'fee.type' => 'nullable|in:month,course,parts,class', 'fee.by' => 'nullable|in:calendar,joined', 'fee.prorate' => 'nullable|boolean', 'fee.amounts' => 'nullable|array', 'fee.amounts.*' => 'integer|min:0', 'fee.parts' => 'nullable|array|max:24', 'fee.parts.*.on' => 'required|date_format:Y-m-d', 'fee.parts.*.amount' => 'required|integer|min:1', 'fee.skip' => 'nullable|array', 'optional' => 'nullable|uuid', 'coupon' => 'nullable|string|max:30', 'friend' => 'nullable|uuid', 'quiet' => 'nullable|boolean', 'waiting' => 'nullable|boolean']);
        [$s, $g] = [Student::need($d['student']), Group::need($d['group'])];
        $g->state === 'active' || throw new Refused('CLOSED', 'এই দলে এখন ভর্তি বন্ধ।', 'This group is closed.');
        $e = Enrolment::byUuid($d['uuid'] ?? null);
        if ($e === null && Enrolment::where('student_id', $s->id)->where('group_id', $g->id)->whereIn('state', ['active', 'paused', 'waiting'])->exists()) {
            throw new Refused('THERE', "$s->name আগেই \"$g->name\"-এ আছে।", 'This student is in this group already.');
        }
        $in = Enrolment::where('group_id', $g->id)->whereIn('state', ['active', 'paused'])->count();
        $full = $g->seats !== null && $in >= $g->seats;
        if ($g->kind === 'extra' && ! Record::where('kind', 'extraask')->where('student_id', $s->id)->where('state', 'yes')->exists()) {
            throw new Refused('ASK_FIRST', 'অতিরিক্ত ক্লাসে নিতে আগে অভিভাবকের লিখিত আবেদন লাগবে।', 'The guardian has to ask for it in writing first.');
        }
        $fee = array_filter($d['fee'] ?? [], fn ($v): bool => $v !== null && $v !== []);
        isset($d['coupon']) && $fee['discounts'][] = self::coupon($d['coupon'], $g);
        $wait = ($d['waiting'] ?? false) || $full;
        $e ??= new Enrolment(['uuid' => $d['uuid'] ?? null, 'student_id' => $s->id, 'group_id' => $g->id]);
        $roll = $d['roll'] ?? null;
        $roll !== null && Enrolment::where('group_id', $g->id)->where('roll', $roll)->whereIn('state', ['active', 'paused'])->where('id', '!=', $e->id ?? 0)->exists() && throw new Refused('ROLL', 'এই রোল আরেকজনের আছে।', 'Somebody else has this roll number.');
        $e->fill(['roll' => $roll ?? $e->roll ?? ($wait ? null : 1 + (int) Enrolment::where('group_id', $g->id)->max('roll')), 'state' => $wait ? 'waiting' : 'active', 'joined_on' => $d['joined_on'] ?? $e->joined_on ?? $at->format('Y-m-d'), 'fee' => $fee ?: $e->fee, 'data' => array_filter(['optional' => $d['optional'] ?? null] + ($e->data ?? []))]);
        $new = ! $e->exists;
        $e->save();
        if ($s->state !== 'active') {
            $s->update(['state' => 'active']);
        }
        if (isset($d['friend'])) {
            Record::create(['kind' => 'referral', 'student_id' => Student::need($d['friend'])->id, 'branch_id' => Tenant::branch()->id, 'data' => ['student' => $d['friend'], 'friend' => $s->uuid], 'member_id' => Tenant::member()?->id]);
        }
        if ($new && ! $wait && ! ($d['quiet'] ?? false)) {
            Billing::joined($e->fresh(), $g);
            // Somebody who joins in the middle of a month that is billed already gets the rest of it now.
            if (Charge::where('group_id', $g->id)->where('period', $at->format('Y-m'))->exists() || $g->kind === 'batch') {
                Billing::month($g, max($e->joined_on->format('Y-m'), $at->format('Y-m')));
            }
        }

        return ['enrolment' => $e->uuid, 'waiting' => $wait, 'roll' => $e->roll];
    }

    /** @return array<string, mixed> */
    private static function coupon(string $code, Group $g): array
    {
        $c = Record::where('kind', 'coupon')->where('is_active', true)->get()->first(fn (Record $r): bool => mb_strtolower($r->data['code']) === mb_strtolower(trim($code)));
        if ($c === null || ($c->data['until'] ?? '9999') < today()->format('Y-m-d') || (($c->data['most'] ?? 0) > 0 && ($c->data['used'] ?? 0) >= $c->data['most'])) {
            throw new Refused('COUPON', 'কুপনটি নেই বা মেয়াদ শেষ।', 'There is no such coupon, or it has ended.');
        }
        $c->update(['data' => ['used' => ($c->data['used'] ?? 0) + 1] + $c->data]);

        return ['head' => $g->kind === 'batch' && ($g->data['fee_type'] ?? 'month') !== 'month' ? 'course' : 'monthly', 'kind' => $c->data['kind'] === 'শতাংশ' ? 'percent' : 'taka', 'value' => $c->data['kind'] === 'শতাংশ' ? $c->data['value'] : $c->data['value'] * 100, 'reason' => 'কুপন '.$c->data['code'], 'to' => $c->data['until'] ?? null] + ['from' => today()->startOfMonth()->format('Y-m-d')];
    }

    /** A lower price for one student, with its reason. Bills that are written stay as they are. */
    public function discount(array $d): array
    {
        $d = In::check($d, ['enrolment' => 'required|uuid', 'head' => 'required|string|max:40', 'kind' => 'required|in:percent,taka', 'value' => 'required|numeric|gt:0', 'reason' => 'required|string|max:200', 'from' => 'required|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'stop' => 'nullable|integer']);
        $e = Enrolment::with('student')->where('uuid', $d['enrolment'])->firstOrFail();
        $d['kind'] === 'taka' || $d['value'] <= 100 || throw new Refused('PERCENT', 'ছাড় ১০০ শতাংশের বেশি হতে পারে না।', 'A discount cannot be more than 100 percent.');
        if ($wait = Approvals::pass('fee.discount', "{$e->student->name}: ".Billing::head($d['head'] === '*' ? 'monthly' : $d['head']).' ছাড় '.($d['kind'] === 'percent' ? Money::digits((string) $d['value']).'%' : Money::taka((int) $d['value'])), $d, $d['reason'])) {
            return $wait;
        }
        $fee = $e->fee ?? [];
        $fee['discounts'][] = array_filter(array_intersect_key($d, array_flip(['head', 'kind', 'value', 'reason', 'from', 'to']))) + ['by' => Approvals::$by ?: [Tenant::member()?->id]];
        $e->update(['fee' => $fee]);
        Audits::note('fee.discount', $e->uuid, $d);

        return ['ok' => true];
    }

    /** From a day on this discount does not count any more. */
    public function discountEnd(array $d): array
    {
        $d = In::check($d, ['enrolment' => 'required|uuid', 'index' => 'required|integer|min:0', 'to' => 'required|date_format:Y-m-d']);
        $e = Enrolment::need($d['enrolment']);
        $fee = $e->fee ?? [];
        isset($fee['discounts'][$d['index']]) || throw new Refused('NOT_FOUND', 'ছাড়টি পাওয়া যায়নি।', 'There is no such discount.');
        $fee['discounts'][$d['index']]['to'] = $d['to'];
        $e->update(['fee' => $fee]);
        Audits::note('fee.discount', $e->uuid, $d);

        return ['ok' => true];
    }

    /** Fees of one enrolment: how it is paid from now on. */
    public function terms(array $d): array
    {
        $d = In::check($d, ['enrolment' => 'required|uuid', 'amounts' => 'present|array', 'amounts.*' => 'nullable|integer|min:0', 'by' => 'nullable|in:calendar,joined', 'optional' => 'nullable|uuid', 'roll' => 'nullable|integer|min:1']);
        $e = Enrolment::need($d['enrolment']);
        Audits::note('fee.terms', $e->uuid, ['before' => $e->fee['amounts'] ?? null, 'after' => $d['amounts']]);
        $e->update(['fee' => array_filter(['amounts' => array_filter($d['amounts'], fn ($v): bool => $v !== null), 'by' => $d['by'] ?? null]) + array_diff_key($e->fee ?? [], ['amounts' => 1]), 'roll' => $d['roll'] ?? $e->roll, 'data' => array_filter(['optional' => $d['optional'] ?? null] + ($e->data ?? []))]);

        return ['ok' => true];
    }

    /** Leaving one group. Other groups of the same student are not touched. */
    public function leave(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['enrolment' => 'required|uuid', 'on' => 'nullable|date_format:Y-m-d', 'why' => 'nullable|string|max:200', 'free' => 'nullable|boolean', 'gone' => 'nullable|boolean']);
        $e = Enrolment::with('student')->where('uuid', $d['enrolment'])->firstOrFail();
        $on = $d['on'] ?? $at->format('Y-m-d');
        $e->update(['state' => 'left', 'left_on' => $on, 'data' => ['why' => $d['why'] ?? null] + ($e->data ?? [])]);
        // Bills for the time after leaving are waived when the office says so; what is owed for before stays.
        if ($d['free'] ?? false) {
            foreach (Charge::where('enrolment_id', $e->id)->where('due_on', '>', $on)->get() as $c) {
                Billing::change($c, -Book::due($c), 'left', $d['why'] ?? 'ছেড়ে গেছে', Tenant::member()?->id);
            }
        }
        $other = Enrolment::where('student_id', $e->student_id)->whereIn('state', ['active', 'paused', 'waiting'])->exists();
        $other || $e->student->update(['state' => ($d['gone'] ?? false) ? 'gone' : 'old']);
        $first = Enrolment::where('group_id', $e->group_id)->where('state', 'waiting')->orderBy('id')->first();

        return ['next' => $first ? $first->student->name : null, 'due' => Book::dues(null, $e->student_id)->sum()];
    }

    /** The seat is free: from the waiting list into the group. */
    public function admit(array $d, CarbonImmutable $at): array
    {
        $e = Enrolment::with('group')->where('uuid', $d['enrolment'] ?? '')->where('state', 'waiting')->firstOrFail();
        $g = $e->group;
        $g->seats !== null && Enrolment::where('group_id', $g->id)->whereIn('state', ['active', 'paused'])->count() >= $g->seats && throw new Refused('FULL', 'এখনো আসন খালি নেই।', 'There is no free seat yet.');
        $e->update(['state' => 'active', 'joined_on' => $at->format('Y-m-d'), 'roll' => 1 + (int) Enrolment::where('group_id', $g->id)->max('roll')]);
        Billing::joined($e, $g);
        $g->kind === 'batch' && Billing::month($g, $at->format('Y-m'));

        return ['roll' => $e->roll];
    }

    /** A break: no bills and no absence for these days. */
    public function pause(array $d): array
    {
        $d = In::check($d, ['enrolment' => 'required|uuid', 'from' => 'required_without:back|nullable|date_format:Y-m-d', 'back' => 'nullable|date_format:Y-m-d']);
        $e = Enrolment::need($d['enrolment']);
        $data = $e->data ?? [];
        if (isset($d['back'])) {
            $n = count($data['pauses'] ?? []) - 1;
            $n >= 0 && $data['pauses'][$n]['to'] = CarbonImmutable::parse($d['back'])->subDay()->format('Y-m-d');
            $e->update(['state' => 'active', 'data' => $data]);
        } else {
            $data['pauses'][] = ['from' => $d['from'], 'to' => null];
            $e->update(['state' => 'paused', 'data' => $data]);
        }

        return ['state' => $e->state];
    }

    /** From one batch into another. What was billed stays with the old one; the new one starts on its day. */
    public function move(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['enrolment' => 'required|uuid', 'to' => 'required|uuid', 'uuid' => 'required|uuid', 'keep_fee' => 'nullable|boolean']);
        $e = Enrolment::with('student', 'group')->where('uuid', $d['enrolment'])->firstOrFail();
        $new = $this->join(['uuid' => null, 'student' => $e->student->uuid, 'group' => $d['to'], 'quiet' => true, 'fee' => $e->fee ?? []], $at);
        $e->update(['state' => 'left', 'left_on' => $at->format('Y-m-d'), 'data' => ['why' => 'দল বদল', 'moved_to' => $new['enrolment']] + ($e->data ?? [])]);
        // The month that is billed is not billed again in the new group.
        $n = Enrolment::need($new['enrolment']);
        if (Charge::where('enrolment_id', $e->id)->where('period', $at->format('Y-m'))->exists()) {
            $n->update(['joined_on' => $at->startOfMonth()->addMonth()->format('Y-m-d'), 'data' => ['moved_from' => $e->uuid, 'came_on' => $at->format('Y-m-d')] + ($n->data ?? [])]);
        }

        return $new;
    }

    /** Everybody who passed goes up. Exceptions are in `stay` and `out`; the old enrolment is finished, never deleted. */
    public function promote(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['from' => 'required|uuid', 'to' => 'nullable|uuid', 'day' => 'required|date_format:Y-m-d', 'again' => 'nullable|uuid', 'stay' => 'nullable|array', 'stay.*' => 'uuid', 'out' => 'nullable|array', 'out.*' => 'uuid', 'by' => 'nullable|in:roll,place', 'exam' => 'nullable|uuid']);
        $from = Group::need($d['from']);
        $all = Enrolment::with('student')->where('group_id', $from->id)->whereIn('state', ['active', 'paused'])->orderBy('roll')->get();
        if (($d['by'] ?? 'roll') === 'place' && isset($d['exam'])) {
            $place = Result::where('exam_id', Exam::need($d['exam'])->id)->where('group_id', $from->id)->pluck('place', 'enrolment_id');
            $all = $all->sortBy(fn (Enrolment $e): int => $place[$e->id] ?? 99999)->values();
        }
        [$up, $stay, $out] = [0, 0, 0];
        foreach ($all as $e) {
            $where = in_array($e->uuid, $d['stay'] ?? [], true) ? ($d['again'] ?? null) : (in_array($e->uuid, $d['out'] ?? [], true) ? null : ($d['to'] ?? null));
            $keep = in_array($e->uuid, $d['stay'] ?? [], true);
            if ($keep && $where === null) {
                $stay++;                                                       // they simply stay in the same group

                continue;
            }
            $e->update(['state' => 'done', 'left_on' => $d['day']]);
            if ($where !== null) {
                $this->join(['student' => $e->student->uuid, 'group' => $where, 'joined_on' => $d['day'], 'fee' => array_intersect_key($e->fee ?? [], ['amounts' => 1, 'discounts' => 1, 'by' => 1]), 'quiet' => true], $at);
                $n = Enrolment::where('student_id', $e->student_id)->latest('id')->first();
                Billing::joined($n->fill(['fee' => ['skip' => ['admission']] + ($n->fee ?? [])]), Group::find($n->group_id));
                $keep ? $stay++ : $up++;
            } else {
                Enrolment::where('student_id', $e->student_id)->whereIn('state', ['active', 'paused'])->exists() || $e->student->update(['state' => 'old']);
                $out++;
            }
        }

        return ['up' => $up, 'stay' => $stay, 'out' => $out];
    }

    /** A batch that is over goes into the archive. */
    public function close(array $d, CarbonImmutable $at): array
    {
        $g = Group::need($d['group'] ?? null);
        foreach (Enrolment::with('student')->where('group_id', $g->id)->whereIn('state', ['active', 'paused', 'waiting'])->get() as $e) {
            $e->update(['state' => $e->state === 'waiting' ? 'left' : 'done', 'left_on' => $at->format('Y-m-d')]);
            Enrolment::where('student_id', $e->student_id)->whereIn('state', ['active', 'paused', 'waiting'])->exists() || $e->student->update(['state' => 'old']);
        }
        $g->update(['state' => 'closed', 'ends_on' => $g->ends_on ?? $at->format('Y-m-d')]);

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ staff and doors

    public function member(array $d): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'role' => 'required|in:head,accountant,office,teacher,warden,librarian,driver,gate,collector', 'name' => 'required|string|max:120', 'phone' => 'nullable|string|max:20', 'staff_no' => 'nullable|string|max:20', 'is_active' => 'nullable|boolean', 'rights' => 'nullable|array', 'rights.*' => 'boolean', 'branch' => 'nullable|uuid', 'data' => 'nullable|array', 'nid' => 'nullable|string|max:40',
            'data.pay' => 'nullable|array', 'data.pay.basic' => 'nullable|integer|min:0', 'data.pay.more' => 'nullable|array|max:20', 'data.pay.less' => 'nullable|array|max:20', 'data.degree' => 'nullable|string|max:200', 'data.title' => 'nullable|string|max:80', 'data.joined_on' => 'nullable|date_format:Y-m-d', 'data.photo' => 'nullable|uuid', 'data.checks' => 'nullable|array', 'data.employed' => 'nullable|boolean', 'data.site' => 'nullable|boolean']);
        $me = Tenant::member();
        $m = Member::byUuid($d['uuid']) ?? new Member(['uuid' => $d['uuid']]);
        if ($m->exists && $m->role === 'owner') {
            throw new Refused('OWNER', 'মালিকের তথ্য GeckoX অ্যাকাউন্ট থেকে আসে।', 'The owner comes from the GeckoX account.');
        }
        if ($me && $me->role !== 'owner' && ($d['role'] === 'head' || $m->role === 'head' || isset($d['rights']))) {
            throw new Refused('NOT_ALLOWED', 'প্রধানের তথ্য ও অনুমতি শুধু মালিক বদলাতে পারেন।', 'Only the owner can change the head and the rights.', 403);
        }
        $m->exists || self::room('max_users', Member::whereIn('role', Member::STAFF)->where('is_active', true)->count());
        $phone = Phone::clean($d['phone'] ?? null);
        filled($d['phone'] ?? null) && $phone === null && throw new Refused('PHONE', 'মোবাইল নম্বর ১১ সংখ্যার হতে হবে।', 'The mobile number needs 11 digits.');
        $was = [$m->phone, $m->role];
        $m->fill(['branch_id' => isset($d['branch']) ? Branch::need($d['branch'])->id : ($m->branch_id ?? Tenant::branch()->id), 'role' => $d['role'], 'name' => $d['name'], 'phone' => $phone, 'staff_no' => $d['staff_no'] ?? $m->staff_no ?? 'S'.Counter::next('staff'), 'is_active' => $d['is_active'] ?? true, 'rights' => array_key_exists('rights', $d) ? array_intersect_key($d['rights'] ?? [], Member::RIGHTS) : $m->rights, 'data' => ($d['data'] ?? []) + ($m->data ?? [])]);
        self::seal($m, $d);
        $m->save();
        $m->is_active || Login::where('member_id', $m->id)->delete();
        Audits::note('member.save', $m->uuid, ['role' => $m->role, 'active' => $m->is_active, 'before' => $was]);

        return ['member' => $m->uuid, 'staff_no' => $m->staff_no];
    }

    /** First PINs, to be printed on slips. They are shown once; afterwards only their hash is kept, and an old one stops working. */
    public function pins(array $d): array
    {
        $d = In::check($d, ['members' => 'nullable|array|max:100', 'members.*' => 'uuid', 'group' => 'nullable|uuid', 'only_new' => 'nullable|boolean']);
        $q = isset($d['group'])
            ? Member::where('role', 'guardian')->whereIn('family_id', Student::whereIn('id', Enrolment::where('group_id', Group::need($d['group'])->id)->whereIn('state', ['active', 'paused'])->select('student_id'))->select('family_id'))
            : Member::whereIn('uuid', $d['members'] ?? []);
        $me = Tenant::member();
        $slips = [];
        foreach ($q->where('role', '!=', 'owner')->where('is_active', true)->when($d['only_new'] ?? false, fn ($q) => $q->whereNull('pin'))->get() as $m) {
            if ($m->isStaff() && $me && ! $me->can('staff') || ($m->role === 'head' && $me && $me->role !== 'owner')) {
                throw new Refused('NOT_ALLOWED', 'স্টাফের পিন বানানোর অনুমতি আপনার নেই।', 'You may not make PINs for staff.', 403);
            }
            $pin = Doors::newPin();
            $m->forceFill(['pin' => Hash::make($pin), 'pin_first' => true, 'pin_misses' => 0, 'pin_locked_until' => null])->save();
            Login::where('member_id', $m->id)->delete();
            $s = $m->student_id ? Student::find($m->student_id) : null;
            $slips[] = ['name' => $m->name, 'role' => $m->role, 'login' => $m->phone ?? $s?->code ?? $m->staff_no, 'pin' => $pin, 'phone' => $m->phone, 'children' => $m->role === 'guardian' ? Student::where('family_id', $m->family_id)->pluck('name')->all() : []];
        }
        Audits::note('pins.make', null, ['count' => count($slips)]);

        return ['slips' => $slips, 'code' => Tenant::institute()->code];
    }

    public function branch(array $d): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'name' => 'required|string|max:120', 'phone' => 'nullable|string|max:20', 'address' => 'nullable|string|max:300', 'is_active' => 'nullable|boolean']);
        $b = Branch::byUuid($d['uuid']) ?? new Branch(['uuid' => $d['uuid']]);
        $b->exists || self::room('max_branches', Branch::where('is_active', true)->count());
        $b->fill(['is_active' => $d['is_active'] ?? true] + $d)->save();
        Branch::where('is_active', true)->exists() || throw new Refused('LAST', 'অন্তত একটি শাখা চালু থাকতে হবে।', 'One campus has to stay.');

        return ['ok' => true];
    }

    /** What somebody chose for themselves: letters, language, whether notifications come. */
    public function prefs(array $d): array
    {
        $d = In::check($d, ['prefs' => 'required|array', 'prefs.language' => 'nullable|in:bn,en,ar', 'prefs.size' => 'nullable|in:s,m,l', 'prefs.quiet' => 'nullable|array', 'prefs.home' => 'nullable|array']);
        $m = Tenant::member();
        $m->update(['prefs' => array_filter(array_intersect_key($d['prefs'], array_flip(['language', 'size', 'quiet', 'home']))) + ($m->prefs ?? [])]);

        return ['ok' => true];
    }
}
