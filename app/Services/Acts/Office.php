<?php

namespace App\Services\Acts;

use App\Exceptions\Refused;
use App\Models\Charge;
use App\Models\Complaint;
use App\Models\ComplaintStep;
use App\Models\Document;
use App\Models\Enrolment;
use App\Models\Group;
use App\Models\Institute;
use App\Models\Member;
use App\Models\Message;
use App\Models\Push;
use App\Models\Record;
use App\Models\Share;
use App\Models\StaffDay;
use App\Models\Student;
use App\Models\Talk;
use App\Services\Billing;
use App\Services\Book;
use App\Services\Notify;
use App\Services\Shares;
use App\Support\Audits;
use App\Support\Counter;
use App\Support\Fields;
use App\Support\In;
use App\Support\Kinds;
use App\Support\Look;
use App\Support\Modules;
use App\Support\Money;
use App\Support\Phone;
use App\Support\Platform;
use App\Support\Reach;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** The registers, notices, papers, talks and settings of the office. */
class Office
{
    // ------------------------------------------------------------------ registers

    /** One line of a register. What a kind needs besides its fields is in before() and after(). */
    public function record(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'kind' => 'required|string|max:20', 'data' => 'required|array', 'state' => 'nullable|string|max:14', 'sure' => 'nullable|boolean']);
        $kind = $d['kind'];
        in_array($kind, Kinds::names(), true) && Kinds::is($kind) || throw new Refused('KIND', 'এই অংশটি আপনার প্রতিষ্ঠানে চালু নেই।', 'This part is not on.');
        $me = Tenant::member();
        $me === null || Kinds::mayWrite($me, $kind) || Reach::no();
        $r = Record::where('kind', $kind)->where('uuid', $d['uuid'])->first();
        $r === null && Record::byUuid($d['uuid']) && throw new Refused('KIND', 'এটি অন্য খাতার লেখা।', 'This belongs to another register.');
        $r ??= new Record(['uuid' => $d['uuid'], 'kind' => $kind, 'member_id' => $me?->id]);
        $data = Fields::clean($kind, $d['data'] + ($r->data ?? []));
        // Things that were written down besides the fields stay.
        $data += array_diff_key($r->data ?? [], array_flip(array_column(Kinds::fields($kind), 'name')));
        $student = isset($data['student']) && $kind !== 'success' ? Student::need($data['student']) : null;
        $student && $me?->isStaff() && Reach::student($student);
        $states = array_keys(Kinds::STATES[$kind] ?? []);
        $state = $d['state'] ?? $r->state ?? $states[0] ?? null;
        $state === null || in_array($state, $states, true) || throw new Refused('STATE', 'এই ধাপ নেই।', 'There is no such step.');
        if ($state !== $r->state && ($right = Kinds::DECIDES[$kind] ?? null) && $state !== $states[0] && $me && ! $me->can($right)) {
            Reach::no();
        }
        $before = $r->exists ? ['state' => $r->state, 'data' => $r->data] : null;
        $day = $data['day'] ?? $data['from'] ?? $data['out'] ?? $data['came'] ?? $data['on'] ?? $data['date'] ?? null;
        $day = is_string($day) && preg_match('/^\d{4}-\d\d-\d\d/', $day, $m) ? $m[0] : ($r->day?->format('Y-m-d') ?? $at->format('Y-m-d'));
        $r->fill(['data' => $data, 'state' => $state, 'student_id' => $student?->id ?? $r->student_id, 'group_id' => isset($data['group']) ? Group::need($data['group'])->id : null, 'day' => $day, 'ref' => $data['member'] ?? $r->ref, 'branch_id' => $r->branch_id ?? $student?->branch_id ?? Tenant::branch()->id]);
        $this->before($r, $before, (bool) ($d['sure'] ?? false));
        $r->save();
        $this->after($r, $before, $at);

        return ['record' => $r->uuid, 'state' => $r->state];
    }

    /** @param array{state: ?string, data: array<string, mixed>}|null $old */
    private function before(Record $r, ?array $old, bool $sure): void
    {
        $x = $r->data;
        $ask = fn (string $bn, string $en) => $sure || throw new Refused('CLASH', $bn, $en, 422, ['ask' => true]);
        switch ($r->kind) {
            case 'slot':
                $hit = Clash::with((int) $x['weekday'], $x['from'], $x['to'], $x['room'] ?? null, $x['member'] ?? null, $r->uuid, null, null, $x['group']);
                $hit && $ask($hit['bn'], $hit['en']);
                $x['from'] < $x['to'] || throw new Refused('TIME', 'শেষের সময় শুরুর পরে হতে হবে।', 'It has to end after it starts.');
                break;
            case 'contract':
                // An agreement that was used is history. A change is a new one with a new day.
                if ($old && $old['data'] != $x && Share::where('data->contract', $r->uuid)->exists()) {
                    throw new Refused('USED', 'এই চুক্তিতে হিসাব হয়ে গেছে, তাই বদলানো যায় না। নতুন তারিখ দিয়ে নতুন চুক্তি লিখুন; আগের মাস যেমন আছে তেমনই থাকবে।', 'This agreement was used. Write a new one from a new day.');
                }
                $x['type'] !== 'আয়ের শতাংশ' || $x['rate'] <= 100 || throw new Refused('RATE', 'শতাংশ ১০০-এর বেশি হতে পারে না।', 'Not more than 100 percent.');
                break;
            case 'bed':
                Record::where('kind', 'bed')->where('is_active', true)->where('uuid', '!=', $r->uuid)->get()->contains(fn (Record $o): bool => $o->data['room'] === $x['room'] && $o->data['bed'] === $x['bed'] && ($o->data['to'] ?? '9999') >= $x['from']) && throw new Refused('BED', 'এই সিটে আরেকজন আছে।', 'Somebody else has this bed.');
                break;
            case 'loan':
                $book = Record::byUuid($x['book']);
                if (! isset($x['back']) && Record::where('kind', 'loan')->where('is_active', true)->where('uuid', '!=', $r->uuid)->get()->filter(fn (Record $o): bool => $o->data['book'] === $x['book'] && ! isset($o->data['back']))->count() >= (int) $book->data['copies']) {
                    throw new Refused('COPIES', 'এই বইয়ের সব কপি বাইরে আছে।', 'All copies are out.');
                }
                break;
            case 'success':
                $s = Student::need($x['student']);
                isset($s->consents['result']) || throw new Refused('CONSENT', "$s->name-এর ফল প্রকাশের লিখিত সম্মতি নেই। আগে প্রোফাইলে সম্মতি যোগ করুন।", 'There is no written consent for this student.');
                break;
            case 'gallery':
                foreach (Student::whereIn('uuid', $x['students'] ?? [])->get() as $s) {
                    isset($s->consents['photo']) || throw new Refused('CONSENT', "$s->name-এর ছবি প্রকাশের লিখিত সম্মতি নেই।", 'There is no written consent for this student.');
                }
                break;
            case 'sponsor':
                if ($r->state === 'yes' && ! isset(Student::need($x['student'])->consents['sponsor'])) {
                    throw new Refused('CONSENT', 'দাতাকে ছাত্রের পরিচয় দেখাতে অভিভাবকের অনুমতি লাগবে।', 'The guardian has to allow this first.');
                }
                break;
            case 'medicine':
                if ($r->state === 'yes' && ($old['state'] ?? null) !== 'yes' && Tenant::member()?->isStaff()) {
                    throw new Refused('CONSENT', 'ওষুধ দেওয়ার অনুমতি শুধু অভিভাবক অ্যাপ থেকে বা লিখিত ফরমে দিতে পারেন।', 'Only the guardian can allow a medicine.');
                }
                break;
            case 'accident':
                if ($old && $r->state === 'seen' && $old['state'] !== 'seen' && Tenant::member()?->isStaff()) {
                    throw new Refused('GUARDIAN', 'অভিভাবক দেখার পর এটি নিজে থেকে বদলাবে।', 'This changes when the guardian has seen it.');
                }
                break;
            case 'fund':
                if ($old && ($old['data']['closed'] ?? false) && ! ($x['closed'] ?? false)) {
                    Audits::note('fund.open', $r->uuid, ['name' => $x['name']]);
                }
                break;
            case 'staffleave':
                $me = Tenant::member();
                $me && ! $me->can('staff') && $x['member'] !== $me->uuid && Reach::no();
                break;
            case 'extraask':
                if ($r->state === 'yes' && ($old['state'] ?? null) !== 'yes' && isset($x['group'])) {
                    $g = Group::need($x['group']);
                    $g->seats && Enrolment::where('group_id', $g->id)->where('state', 'active')->count() >= $g->seats && throw new Refused('FULL', 'এই ক্লাসে আর আসন নেই।', 'There is no free seat.');
                }
                break;
        }
    }

    /** @param array{state: ?string, data: array<string, mixed>}|null $old */
    private function after(Record $r, ?array $old, CarbonImmutable $at): void
    {
        $x = $r->data;
        $s = $r->student_id ? Student::find($r->student_id) : null;
        $tell = fn (string $event, string $title, string $words, string $link = '') => $s && Notify::family($s, 'notice', $title, ['title' => "$s->name", 'body' => $words], $link ?: '/child/'.$s->uuid, "$event:$r->uuid:".($r->state ?? ''));
        $turned = $r->state !== ($old['state'] ?? null);
        switch ($r->kind) {
            case 'bed':
                // One bed at a time.
                foreach (Record::where('kind', 'bed')->where('student_id', $r->student_id)->where('is_active', true)->where('id', '!=', $r->id)->get() as $o) {
                    isset($o->data['to']) || $o->update(['data' => ['to' => max($o->data['from'], CarbonImmutable::parse($x['from'])->subDay()->format('Y-m-d'))] + $o->data]);
                }
                break;
            case 'leave':
                $turned && $r->state !== 'waiting' && $tell('leave', 'ছুটির আবেদন', 'ছুটির আবেদন '.($r->state === 'yes' ? 'মঞ্জুর হয়েছে।' : 'মঞ্জুর হয়নি।'));
                break;
            case 'claim':
                $turned && $r->state === 'no' && $tell('claim', 'টাকা জমা মেলেনি', 'আপনার পাঠানো জমার তথ্য হিসাবের সাথে মেলেনি। অফিসে যোগাযোগ করুন।', '/fees');
                break;
            case 'accident':
                $old === null && $tell('accident', 'জরুরি খবর', 'ছোট একটি দুর্ঘটনা হয়েছে: '.$x['what'].' ব্যবস্থা: '.$x['did'].' অ্যাপে খুলে জানান যে দেখেছেন।');
                break;
            case 'sick':
                $old === null && $tell('sick', 'অসুস্থতার খবর', $x['what'].'। ব্যবস্থা: '.$x['did']);
                break;
            case 'medicine':
                $old === null && $tell('medicine', 'ওষুধের অনুমতি দরকার', $x['name'].', '.$x['dose'].', '.$x['times'].'। অ্যাপে অনুমতি দিন।');
                break;
            case 'behave':
                $old === null && $tell('behave', $x['type'], $x['title']);
                break;
            case 'care':
                $old === null && $tell('care', 'বাড়তি যত্ন', $x['subject'].': '.$x['plan']);
                break;
            case 'pickup':
                $turned && $r->state === 'yes' && $tell('pickup', 'নেওয়ার অনুমতি', $x['name'].' এখন থেকে শিশুকে নিতে পারবেন।');
                break;
            case 'outing':
                $old === null && $r->state === 'waiting' && $tell('outing', 'বের হওয়ার অনুমতি দরকার', $x['why'].'। অ্যাপে অনুমতি দিন।');
                $turned && in_array($r->state, ['out', 'back'], true) && $tell('outing', $r->state === 'out' ? 'বের হয়েছে' : 'ফিরেছে', ($r->state === 'out' ? 'বের হয়েছে ' : 'ফিরে এসেছে ').Money::digits($at->format('H:i')).' টায়।');
                if ($turned && $r->state === 'back' && ! isset($x['back'])) {
                    $r->update(['data' => ['back' => $at->format('Y-m-d\TH:i')] + $x]);
                }
                break;
            case 'cover':
                $m = Member::byUuid($x['member']);
                $slot = Record::byUuid($x['slot']);
                $m && $slot && Notify::write(collect([$m]), 'cover', 'বদলি ক্লাস', Group::find($slot->group_id)?->name.', '.($slot->data['subject'] ?? '').', '.Money::digits($slot->data['from']).' - '.Money::digits($slot->data['to']), '/', "cover:$r->uuid");
                break;
            case 'staffleave':
                $m = Member::byUuid($x['member']);
                $old === null && Notify::staff('leave', 'ছুটির আবেদন', $m->name.': '.$x['why'], '/records/staffleave', "staffleave:$r->uuid", 'staff');
                if ($turned && $r->state === 'yes') {
                    for ($d = CarbonImmutable::parse($x['from']); $d->format('Y-m-d') <= $x['to'] && $d->diffInDays($x['from'], true) < 200; $d = $d->addDay()) {
                        StaffDay::updateOrCreate(['member_id' => $m->id, 'day' => $d->format('Y-m-d')], ['state' => 'E', 'note' => $x['type']]);
                    }
                }
                $turned && $r->state !== 'waiting' && Notify::write(collect([$m]), 'leave', 'ছুটির আবেদন', $r->state === 'yes' ? 'মঞ্জুর হয়েছে।' : 'মঞ্জুর হয়নি।', '/', "staffleave:$r->uuid:$r->state");
                break;
            case 'loan':
                $fine = (int) ($x['fine'] ?? 0);
                $e = Enrolment::where('student_id', $r->student_id)->latest('id')->first();
                $fine > 0 && $e && Billing::charge($e, 'fine', "loan-$r->uuid", 'লাইব্রেরির জরিমানা', $fine, $at->format('Y-m-d'), [], 0);
                break;
            case 'boardform':
                $e = Enrolment::where('student_id', $r->student_id)->latest('id')->first();
                ($x['fee'] ?? 0) > 0 && $e && Billing::charge($e, 'board', "board-$r->uuid", $x['exam'].' ফরম পূরণ', (int) $x['fee'], $at->format('Y-m-d'), [], 0);
                break;
            case 'demo':
                $lead = Record::byUuid($x['lead']);
                in_array($lead?->state, ['new', 'talking'], true) && $lead->update(['state' => 'demo']);
                break;
            case 'holiday':
                if ($old === null && $x['to'] >= $at->format('Y-m-d')) {
                    foreach (Notify::students(['type' => 'all']) as $one) {
                        Notify::family($one, 'closed', 'ছুটি', ['day' => Money::day(CarbonImmutable::parse($x['from'])).($x['to'] !== $x['from'] ? ' থেকে '.Money::day(CarbonImmutable::parse($x['to'])) : ''), 'why' => $x['name']], '/notices', "holiday:$r->uuid:$one->uuid");
                    }
                }
                break;
            case 'extraask':
                if ($turned && $r->state === 'yes' && isset($x['group'])) {
                    app(People::class)->join(['student' => $s->uuid, 'group' => $x['group']], $at);
                }
                $turned && $r->state !== 'waiting' && $tell('extraask', 'অতিরিক্ত ক্লাস', $r->state === 'yes' ? 'আবেদন গৃহীত হয়েছে।' : 'আবেদন নেওয়া হয়নি।');
                break;
            case 'handin':
                $turned && $r->state === 'seen' && $tell('handin', 'বাড়ির কাজ দেখা হয়েছে', $x['remark'] ?? 'শিক্ষক দেখেছেন।');
                break;
            case 'gallery': case 'success': case 'course': case 'notice':
                Cache::forget('site:'.Tenant::id());
                break;
        }
    }

    /** Out of the list, but still in the book. */
    public function gone(array $d): array
    {
        $r = Record::need(In::check($d, ['record' => 'required|uuid'])['record']);
        $me = Tenant::member();
        $me === null || Kinds::mayWrite($me, $r->kind) || Reach::no();
        in_array($r->kind, ['handover', 'accident', 'payslip'], true) && throw new Refused('KEEP', 'এই রেকর্ড মোছা যায় না।', 'This record is kept.');
        if ($r->kind === 'contract' && Share::where('data->contract', $r->uuid)->exists()) {
            throw new Refused('USED', 'এই চুক্তিতে হিসাব হয়ে গেছে, তাই মোছা যায় না।', 'This agreement was used.');
        }
        if ($r->kind === 'fund' && Book::fund($r->uuid) !== 0) {
            throw new Refused('FUND', 'এই ফান্ডে টাকা আছে, তাই বাদ দেওয়া যায় না।', 'There is money in this fund.');
        }
        $r->update(['is_active' => false]);
        Audits::note('record.gone', $r->uuid, ['kind' => $r->kind, 'data' => $r->data]);
        Cache::forget('site:'.Tenant::id());

        return ['ok' => true];
    }

    public function notice(array $d, CarbonImmutable $at): array
    {
        $r = $this->record(['kind' => 'notice'] + $d, $at);
        $n = Record::need($r['record']);
        $to = $n->data['to'];
        $body = mb_substr($n->data['body'], 0, 300);
        foreach (Notify::students($to) as $s) {
            Notify::family($s, 'notice', $n->data['title'], ['title' => $n->data['title'], 'body' => $body], '/notices', "notice:$n->uuid:$s->uuid", $to['type'] === 'due');
        }
        if (in_array($to['type'], ['staff', 'all'], true)) {
            Notify::write(Member::whereIn('role', Member::STAFF)->where('is_active', true)->where('id', '!=', Tenant::member()?->id)->get(), 'notice', $n->data['title'], $body, '/notices', "notice:$n->uuid");
        }

        return $r;
    }

    public function staffLeave(array $d, CarbonImmutable $at): array
    {
        return $this->record(['uuid' => $d['uuid'] ?? null, 'kind' => 'staffleave', 'data' => ['member' => Tenant::member()->uuid] + (array) ($d['data'] ?? [])], $at);
    }

    // ------------------------------------------------------------------ the gate of small children

    /**
     * Somebody comes for a child. Only people on the list, or with the PIN the guardian made for today. Everybody else is a warning to the head,
     * the gate and the guardian, and the child stays.
     */
    public function handover(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'student' => 'required|uuid', 'pickup' => 'nullable|uuid', 'pin' => 'nullable|string|max:8', 'person' => 'required_without:pickup|nullable|string|max:120', 'relation' => 'nullable|string|max:60', 'note' => 'nullable|string|max:200']);
        $s = Student::need($d['student']);
        $write = fn (string $person, ?string $relation, string $how) => Record::create(['uuid' => $d['uuid'], 'kind' => 'handover', 'student_id' => $s->id, 'day' => $at->format('Y-m-d'), 'branch_id' => $s->branch_id, 'member_id' => Tenant::member()?->id, 'data' => array_filter(['student' => $s->uuid, 'person' => $person, 'relation' => $relation, 'how' => $how, 'note' => $d['note'] ?? null, 'at' => $at->format('H:i')])]);
        $p = isset($d['pickup']) ? Record::where('kind', 'pickup')->where('student_id', $s->id)->where('uuid', $d['pickup'])->where('state', 'yes')->where('is_active', true)->first() : null;
        $good = $p !== null;
        [$person, $relation, $how] = $p ? [$p->data['name'], $p->data['relation'], 'তালিকার মানুষ'] : [$d['person'] ?? 'অচেনা', $d['relation'] ?? null, 'এককালীন পিন'];
        if (! $good && filled($d['pin'] ?? null)) {
            $kept = $s->data['pickup_pin'] ?? null;
            $good = $kept && $kept['until'] >= now()->toIso8601String() && Hash::check($d['pin'], $kept['pin']);
            $good && $s->update(['data' => array_diff_key($s->data, ['pickup_pin' => 1])]);
        }
        // Whoever may never take the child, whatever else is right.
        $name = fn (string $x): string => mb_strtolower(preg_replace('/\s+/u', '', $x));
        $blocked = Record::where('kind', 'blocked')->where('student_id', $s->id)->where('is_active', true)->get()->first(fn (Record $b): bool => $name($b->data['name']) === $name($person));
        if ($good && $blocked === null) {
            $write($person, $relation, $how);
            Notify::family($s, 'notice', 'শিশুকে নেওয়া হয়েছে', ['title' => $s->name, 'body' => "$person নিয়ে গেছেন, ".Money::digits($at->format('H:i')).' টায়।'], '/child/'.$s->uuid, "handover:{$d['uuid']}");

            return ['given' => true];
        }
        $write($person, $relation, 'ফিরিয়ে দেওয়া হয়েছে');
        $words = "$person এসেছেন $s->name-কে নিতে। নেওয়ার অনুমতি নেই".($blocked ? ', এবং তাঁকে নিতে নিষেধ করা আছে।' : '।');
        Audits::note('pickup.refused', $s->uuid, ['person' => $person, 'blocked' => (bool) $blocked]);
        Notify::staff('danger', 'সতর্কতা: অনুমতি নেই', $words, '/pickup', "danger:{$d['uuid']}", 'blocked');
        // The guardian hears that somebody came, but not that there is a secret list.
        Notify::family($s, 'notice', 'সতর্কতা', ['title' => $s->name, 'body' => "$person নিতে এসেছেন, কিন্তু তাঁর অনুমতি নেই। শিশুকে দেওয়া হয়নি। চেনা হলে অ্যাপ থেকে পিন দিন।"], '/child/'.$s->uuid, "danger:{$d['uuid']}");

        return ['given' => false, 'blocked' => $blocked !== null && (bool) Tenant::member()?->can('blocked'), 'bn' => 'শিশুকে দেবেন না। প্রধান ও অভিভাবককে জানানো হয়েছে।', 'en' => 'Do not hand over the child. The head and the guardian were told.'];
    }

    /** A dose that was given, with the time and who gave it. */
    public function give(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['record' => 'required|uuid', 'note' => 'nullable|string|max:200']);
        $r = Record::where('kind', 'medicine')->where('uuid', $d['record'])->firstOrFail();
        $r->state === 'yes' || throw new Refused('CONSENT', 'অভিভাবকের লিখিত অনুমতি ছাড়া ওষুধ দেওয়া যাবে না।', 'No medicine without the written yes of the guardian.');
        $r->data['until'] >= $at->format('Y-m-d') || throw new Refused('ENDED', 'এই ওষুধের মেয়াদ শেষ।', 'The days for this medicine are over.');
        $r->update(['data' => ['given' => [...($r->data['given'] ?? []), ['at' => $at->format('Y-m-d H:i'), 'by' => Tenant::member()?->name, 'note' => $d['note'] ?? '']]] + $r->data]);
        Notify::family(Student::find($r->student_id), 'notice', 'ওষুধ দেওয়া হয়েছে', ['title' => $r->data['name'], 'body' => Money::digits($at->format('H:i')).' টায় দেওয়া হয়েছে।'], '/child/'.$r->data['student'], "dose:$r->uuid:".$at->getTimestamp());

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ papers with a QR code

    public const PAPERS = ['tc' => 'ছাড়পত্র', 'praise' => 'প্রশংসাপত্র', 'proof' => 'প্রত্যয়নপত্র', 'course' => 'কোর্স সমাপ্তির সনদ', 'hifz' => 'হিফজ সনদ', 'award' => 'পুরস্কারের সনদ'];

    public function document(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'type' => 'required|in:'.implode(',', array_keys(self::PAPERS)), 'student' => 'required|uuid', 'text' => 'nullable|string|max:2000', 'group' => 'nullable|uuid', 'sure' => 'nullable|boolean', 'data' => 'nullable|array', 'data.*' => 'nullable|string|max:300']);
        $s = Student::with('family')->where('uuid', $d['student'])->firstOrFail();
        $due = (int) Book::dues(null, $s->id)->sum();
        if ($d['type'] === 'tc' && $due > 0 && ! ($d['sure'] ?? false)) {
            throw new Refused('DUE', 'এখনো '.Money::taka($due).' বাকি আছে। তবু ছাড়পত্র দেবেন?', 'There is still something to pay. Make it anyway?', 422, ['ask' => true]);
        }
        $e = Enrolment::with('group')->where('student_id', $s->id)->when($d['group'] ?? null, fn ($q, $g) => $q->where('group_id', Group::need($g)->id))->latest('id')->first();
        $doc = Document::create(['uuid' => $d['uuid'], 'type' => $d['type'], 'no' => strtoupper($d['type']).'-'.$at->format('Y').'-'.str_pad((string) Counter::next("doc:{$d['type']}:".$at->format('Y')), 4, '0', STR_PAD_LEFT), 'student_id' => $s->id, 'day' => $at->format('Y-m-d'), 'token' => Str::random(24), 'member_id' => Tenant::member()?->id,
            // As it was on that day. Later changes of the student do not change a paper that was handed out.
            'data' => array_filter(['name' => $s->name, 'name_en' => $s->name_en, 'father' => $s->family->data['father'] ?? null, 'mother' => $s->family->data['mother'] ?? null, 'address' => $s->family->address, 'born_on' => $s->born_on?->format('Y-m-d'), 'code' => $s->code, 'group' => $e ? trim($e->group->name.' '.$e->group->section) : null, 'roll' => $e?->roll, 'joined_on' => $e?->joined_on?->format('Y-m-d'), 'text' => $d['text'] ?? null] + ($d['data'] ?? []))]);
        if ($d['type'] === 'tc') {
            foreach (Enrolment::where('student_id', $s->id)->whereIn('state', ['active', 'paused', 'waiting'])->get() as $one) {
                $one->update(['state' => 'left', 'left_on' => $at->format('Y-m-d'), 'data' => ['why' => 'ছাড়পত্র'] + ($one->data ?? [])]);
            }
            $s->update(['state' => 'old']);
        }

        return ['no' => $doc->no, 'token' => $doc->token];
    }

    public function documentCancel(array $d): array
    {
        $d = In::check($d, ['document' => 'required|uuid', 'reason' => 'required|string|min:3|max:300']);
        Document::need($d['document'])->update(['cancelled' => $d['reason']]);
        Audits::note('document.cancel', $d['document'], ['reason' => $d['reason']]);

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ talks

    /**
     * Words between the teachers and the guardian of a child, which the head can read; or the open questions of a batch. There is no way for a
     * teacher and a student to write to each other alone.
     */
    public function talk(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'student' => 'nullable|uuid', 'group' => 'nullable|uuid', 'thread' => 'nullable|uuid', 'body' => 'required|string|max:2000', 'file' => 'nullable|uuid']);
        $me = Tenant::member();
        if (isset($d['group'])) {
            Modules::has('qna') || Reach::no();
            $g = Reach::group(Group::need($d['group']));
            $t = Talk::create(['uuid' => $d['uuid'], 'group_id' => $g->id, 'thread' => $d['thread'] ?? null, 'member_id' => $me->id, 'side' => $me->isStaff() ? 'staff' : 'home', 'body' => $d['body'], 'file' => $d['file'] ?? null]);
            if (! $me->isStaff()) {
                Notify::write(Member::whereIn('uuid', Shares::teachers($g))->get(), 'talk', 'নতুন প্রশ্ন', "$g->name: ".mb_substr($d['body'], 0, 120), '/qna/'.$g->uuid, "talk:$t->uuid");
            } elseif (isset($d['thread']) && ($asked = Talk::byUuid($d['thread'])) && $asked->member_id !== $me->id) {
                Notify::write(Member::whereKey($asked->member_id)->get(), 'talk', 'প্রশ্নের উত্তর', mb_substr($d['body'], 0, 200), '/qna/'.$g->uuid, "talk:$t->uuid");
            }

            return ['ok' => true];
        }
        Modules::has('talks') || Reach::no();
        $me->role === 'student' && throw new Refused('GUARDIAN', 'শিক্ষকের সাথে বার্তা শুধু অভিভাবক লিখতে পারেন।', 'Only guardians can write to teachers.', 403);
        $s = Reach::student(Student::need($d['student'] ?? null));
        $i = Tenant::institute();
        $now = $at->format('H:i');
        if (! $me->isStaff() && ($now < $i->setting('talk_from') || $now > $i->setting('talk_to'))) {
            throw new Refused('HOURS', 'বার্তা পাঠানো যায় '.Money::digits($i->setting('talk_from')).' থেকে '.Money::digits($i->setting('talk_to')).' পর্যন্ত। জরুরি হলে ফোন করুন।', 'Messages can be written between '.$i->setting('talk_from').' and '.$i->setting('talk_to').'.');
        }
        $t = Talk::create(['uuid' => $d['uuid'], 'student_id' => $s->id, 'member_id' => $me->id, 'side' => $me->isStaff() ? 'staff' : 'home', 'body' => $d['body'], 'file' => $d['file'] ?? null]);
        if ($me->isStaff()) {
            Notify::write(Member::where('role', 'guardian')->where('family_id', $s->family_id)->where('is_active', true)->get(), 'talk', $s->name, mb_substr($d['body'], 0, 200), '/talk/'.$s->uuid, "talk:$t->uuid", $s->id);
        } else {
            $groups = Group::whereIn('id', Enrolment::where('student_id', $s->id)->where('state', 'active')->select('group_id'))->pluck('teacher_id')->filter();
            $to = Member::whereIn('id', $groups)->where('is_active', true)->get();
            $to->isEmpty() ? Notify::staff('talk', $s->name, mb_substr($d['body'], 0, 200), '/talk/'.$s->uuid, "talk:$t->uuid", 'notice') : Notify::write($to, 'talk', $s->name, mb_substr($d['body'], 0, 200), '/talk/'.$s->uuid, "talk:$t->uuid");
        }

        return ['ok' => true];
    }

    public function talkGone(array $d): array
    {
        $t = Talk::need($d['talk'] ?? null);
        $t->update(['is_active' => false]);
        Audits::note('talk.gone', $t->uuid, ['body' => $t->body]);

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ complaints

    /** Who reads complaints: the two people the institute chose. Whoever it is about never sees it, and it says nowhere that it exists. @return list<string> */
    public static function keepers(?Member $against = null): array
    {
        $all = array_values((array) Tenant::institute()->setting('complaint_to'));
        $all = $all ?: Member::whereIn('role', ['owner', 'head'])->where('is_active', true)->orderBy('id')->limit(2)->pluck('uuid')->all();
        $left = array_values(array_filter($all, fn (string $u): bool => $u !== $against?->uuid));

        return $left ?: Member::where('role', 'owner')->where('id', '!=', $against?->id ?? 0)->pluck('uuid')->all();
    }

    public function complaint(array $d): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'kind' => 'required|in:নির্যাতন,হয়রানি,বুলিং,অনিরাপদ আচরণ,অন্যান্য', 'body' => 'required|string|min:5|max:5000', 'about' => 'nullable|string|max:160', 'against' => 'nullable|uuid', 'contact' => 'nullable|string|max:160', 'named' => 'nullable|boolean']);
        Modules::has('safety') || Reach::no();
        $against = isset($d['against']) ? Member::whereIn('role', Member::STAFF)->where('uuid', $d['against'])->first() : null;
        $for = self::keepers($against);
        $c = Complaint::create(['uuid' => $d['uuid'], 'kind' => $d['kind'], 'body' => $d['body'], 'about' => $d['about'] ?? null, 'against_id' => $against?->id, 'by_id' => ($d['named'] ?? false) ? Tenant::member()?->id : null, 'contact' => $d['contact'] ?? null, 'track' => strtoupper(Str::random(10)), 'for' => $for]);
        Notify::write(Member::whereIn('uuid', $for)->where('is_active', true)->get(), 'safety', 'গোপন অভিযোগ', 'একটি নতুন অভিযোগ এসেছে। খুলে দেখুন।', '/safety', "complaint:$c->uuid");

        return ['track' => $c->track];
    }

    public function complaintStep(array $d): array
    {
        $d = In::check($d, ['complaint' => 'required|uuid', 'body' => 'required|string|max:3000', 'state' => 'nullable|in:open,looking,done']);
        $c = Complaint::where('uuid', $d['complaint'])->firstOrFail();
        in_array(Tenant::member()->uuid, $c->for, true) || Reach::no();
        ComplaintStep::create(['complaint_id' => $c->id, 'member_id' => Tenant::member()->id, 'state' => $d['state'] ?? null, 'body' => $d['body']]);

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ messages from the phone of the office

    /** "Messages of today": somebody pressed WhatsApp or SMS. */
    public function shared(array $d): array
    {
        $d = In::check($d, ['ids' => 'nullable|array|max:100', 'ids.*' => 'integer', 'by' => 'required|in:whatsapp,sms,phone', 'event' => 'nullable|string|max:20', 'student' => 'nullable|uuid', 'body' => 'nullable|string|max:400', 'to' => 'nullable|string|max:20']);
        Push::whereIn('id', $d['ids'] ?? [])->update(['shared_at' => now(), 'shared_by' => $d['by']]);
        if (isset($d['event'])) {
            Message::create(['id' => (string) Str::uuid(), 'channel' => 'share', 'event' => $d['event'], 'address' => Phone::clean($d['to'] ?? null) ?? '', 'body' => $d['body'] ?? '', 'state' => 'sent', 'month' => now()->format('Y-m'), 'ref' => isset($d['student']) ? 'student:'.$d['student'] : null]);
        }

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ a coaching centre has to close for a while

    /** One order for everything: the timetable stands still, everybody hears it, and the month is made cheaper or the courses longer. */
    public function closure(array $d, CarbonImmutable $at): array
    {
        $d = In::check($d, ['uuid' => 'required|uuid', 'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from', 'why' => 'required|string|max:200', 'how' => 'required|in:less,longer,none']);
        Record::byUuid($d['uuid']) && throw new Refused('THERE', 'এই আদেশ আগেই লেখা হয়েছে।', 'This was written already.');
        [$from, $to] = [CarbonImmutable::parse($d['from']), CarbonImmutable::parse($d['to'])];
        $days = (int) $from->diffInDays($to) + 1;
        $changed = 0;
        foreach (Group::where('kind', 'batch')->where('state', 'active')->get() as $g) {
            if ($d['how'] === 'longer' && $g->ends_on) {
                $g->update(['ends_on' => $g->ends_on->copy()->addDays($days)]);
                $changed++;
            }
            if ($d['how'] === 'less') {
                foreach (Charge::where('group_id', $g->id)->where('head', 'monthly')->whereBetween('period', [$from->format('Y-m'), $to->format('Y-m')])->get() as $c) {
                    $first = CarbonImmutable::parse("$c->period-01");
                    $last = $first->endOfMonth()->startOfDay();
                    $off = (int) max($first, $from)->diffInDays(min($last, $to)) + 1;
                    Billing::change($c, -(int) (round(($c->amount - $c->discount) * $off / $last->day / 100) * 100), 'closure', $d['why']) && $changed++;
                }
            }
        }
        // Months that are billed later take it off too (Billing::part).
        Record::create(['uuid' => $d['uuid'], 'kind' => 'closure', 'day' => $d['from'], 'branch_id' => Tenant::branch()->id, 'member_id' => Tenant::member()?->id, 'data' => array_intersect_key($d, array_flip(['from', 'to', 'why', 'how']))]);
        foreach (Notify::students(['type' => 'all']) as $s) {
            Notify::family($s, 'closed', 'প্রতিষ্ঠান বন্ধ', ['day' => Money::day($from).' থেকে '.Money::day($to), 'why' => $d['why']], '/notices', "closure:{$d['uuid']}:$s->uuid");
        }
        Record::create(['kind' => 'notice', 'day' => $at->format('Y-m-d'), 'branch_id' => Tenant::branch()->id, 'member_id' => Tenant::member()?->id, 'data' => ['title' => 'প্রতিষ্ঠান বন্ধ থাকবে', 'body' => Money::day($from).' থেকে '.Money::day($to).' পর্যন্ত সব ব্যাচ বন্ধ। কারণ: '.$d['why'].'। '.['less' => 'এই দিনগুলোর ফি বাদ যাবে।', 'longer' => 'কোর্সের মেয়াদ '.Money::digits((string) $days).' দিন বাড়ানো হয়েছে।', 'none' => ''][$d['how']], 'to' => ['type' => 'all', 'ids' => []], 'site' => true]]);
        Audits::note('closure.make', $d['uuid'], $d);

        return ['days' => $days, 'changed' => $changed];
    }

    // ------------------------------------------------------------------ settings

    private const SETTINGS = [
        'modules' => 'array', 'modules.*' => 'boolean', 'words' => 'array', 'words.*' => 'nullable|string|max:60', 'language' => 'in:bn,en,ar', 'hijri_shift' => 'integer|between:-2,2', 'weekend' => 'array', 'weekend.*' => 'integer|between:0,6', 'solo' => 'boolean',
        'look' => 'array', 'look.body' => 'nullable|string|max:20', 'look.heading' => 'nullable|string|max:20', 'look.size' => 'nullable|in:s,m,l',
        'banks' => 'array|max:20', 'banks.*.id' => 'required|string|max:12|alpha_num', 'banks.*.name' => 'required|string|max:80', 'spend_heads' => 'array|max:80', 'spend_heads.*' => 'string|max:60', 'fee_heads' => 'array|max:60', 'fee_heads.*' => 'string|max:60', 'area' => 'in:metro,district,other',
        'due_day' => 'integer|between:1,31', 'late_fee' => 'integer|min:0', 'late_most' => 'integer|min:0', 'refund_days' => 'integer|between:0,365', 'bank_only' => 'boolean', 'voucher_limit' => 'integer|min:0', 'discount_limit' => 'integer|min:0', 'discounts' => 'array|max:30', 'discounts.*' => 'string|max:60', 'month_by' => 'in:calendar,joined',
        'grading' => 'array', 'show_place' => 'boolean', 'mark_design' => 'in:classic,table,compact', 'card_design' => 'in:board,plain,tall', 'present_needed' => 'numeric|between:0,100', 'risk_days' => 'integer|between:1,60', 'risk_months' => 'integer|between:1,24',
        'talk_from' => 'date_format:H:i', 'talk_to' => 'date_format:H:i', 'waqts' => 'array', 'waqts.*' => 'in:fajr,zuhr,asr,maghrib,isha', 'late_after' => 'date_format:H:i', 'staff_late_after' => 'date_format:H:i',
        'mushaf' => 'array', 'mushaf.pages' => 'nullable|array|size:30', 'mushaf.pages.*' => 'integer|between:1,60', 'mushaf.name' => 'nullable|string|max:80', 'hifz_words' => 'array', 'hifz_words.*' => 'string|max:40', 'para_days' => 'integer|between:1,365',
        'meals' => 'array|max:5', 'meals.*' => 'string|max:40', 'meal_weight' => 'array', 'meal_weight.*' => 'numeric|between:0,3', 'meal_rate' => 'integer|min:0', 'complaint_to' => 'array|max:2', 'complaint_to.*' => 'uuid', 'devices' => 'array|max:20', 'devices.*.sn' => 'required|string|max:40', 'devices.*.name' => 'nullable|string|max:60',
        'texts' => 'array', 'texts.*' => 'nullable|string|max:600', 'receipt_note' => 'nullable|string|max:300', 'signatures' => 'array|max:4', 'signatures.*' => 'string|max:60', 'site' => 'array', 'extra' => 'array', 'student_login' => 'boolean',
    ];

    public function institute(array $d): array
    {
        $rules = ['name' => 'nullable|string|max:160', 'name_en' => 'nullable|string|max:160', 'name_ar' => 'nullable|string|max:160', 'phone' => 'nullable|string|max:20', 'address' => 'nullable|string|max:300', 'kinds' => 'nullable|array|min:1', 'kinds.*' => 'in:'.implode(',', array_keys(Modules::KINDS)), 'settings' => 'nullable|array', 'gateway' => 'nullable|array', 'gateway.name' => 'nullable|in:sslcommerz,bkash,none', 'gateway.keys' => 'nullable|array', 'gateway.keys.*' => 'nullable|string|max:300'];
        foreach (self::SETTINGS as $key => $rule) {
            $rules["settings.$key"] = str_contains($rule, 'required') ? $rule : "sometimes|$rule";
        }
        $all = $d['settings'] ?? [];
        $d = In::check($d, $rules);
        // Lists such as the fee heads come whole; the check drops nothing of them.
        $new = array_intersect_key($all, array_filter(self::SETTINGS, fn (string $k): bool => ! str_contains($k, '.'), ARRAY_FILTER_USE_KEY));
        $i = Institute::findOrFail(Tenant::id());
        $me = Tenant::member();
        if (isset($d['kinds']) && $d['kinds'] !== $i->kinds) {
            $me?->role === 'owner' || Reach::no();
            $closed = array_diff($d['kinds'], $i->kinds, Platform::openKinds());
            $closed && throw new Refused('KIND', 'এই ধরনে এখন নতুন করে যুক্ত হওয়া বন্ধ আছে।', 'This kind is closed for new customers.');
            $i->kinds = array_values(array_unique($d['kinds']));
        }
        foreach (['body', 'heading'] as $k) {
            $font = $new['look'][$k] ?? null;
            $font === null || isset(Look::fonts($k === 'body')[$font]) || throw new Refused('FONT', 'এই ফন্ট তালিকায় নেই।', 'This font is not in the list.');
        }
        if (isset($new['complaint_to']) && $me?->role !== 'owner') {
            Reach::no();
        }
        $i->fill(array_filter(['name' => $d['name'] ?? null, 'name_en' => $d['name_en'] ?? null, 'name_ar' => $d['name_ar'] ?? null, 'address' => $d['address'] ?? null, 'phone' => Phone::clean($d['phone'] ?? null)], fn ($v): bool => $v !== null));
        $before = array_intersect_key($i->settings, $new);
        $i->settings = array_replace($i->settings, $new);
        if (isset($d['gateway'])) {
            $me?->role === 'owner' || Reach::no();
            $i->secrets = ($d['gateway']['name'] ?? 'none') === 'none' ? null : ['gateway' => $d['gateway']['name'], 'keys' => array_filter($d['gateway']['keys'] ?? []) + ($i->secrets['keys'] ?? [])];
        }
        $i->rev = Institute::whereKey($i->id)->value('rev');
        $i->save();
        Audits::note('institute.save', null, ['before' => $before, 'after' => $new, 'gateway' => isset($d['gateway']) ? $d['gateway']['name'] ?? null : null]);
        Cache::forget('site:'.$i->id);
        Tenant::institute()->refresh();

        return ['ok' => true];
    }
}
