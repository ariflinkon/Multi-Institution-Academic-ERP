<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Refused;
use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Audit;
use App\Models\Charge;
use App\Models\Complaint;
use App\Models\ComplaintStep;
use App\Models\Enrolment;
use App\Models\Entry;
use App\Models\Exam;
use App\Models\Institute;
use App\Models\Login;
use App\Models\Member;
use App\Models\Message;
use App\Models\Paper;
use App\Models\Push;
use App\Models\Record;
use App\Models\Result;
use App\Models\Seen;
use App\Models\Student;
use App\Services\Acts\Exams;
use App\Services\Billing;
use App\Services\Book;
use App\Services\Desk;
use App\Services\FamilyView;
use App\Services\Feed;
use App\Services\Gateway;
use App\Services\Grader;
use App\Services\Hifz;
use App\Services\Messenger;
use App\Services\Notify;
use App\Services\Pusher;
use App\Services\Reports;
use App\Support\Audits;
use App\Support\Modules;
use App\Support\Money;
use App\Support\Reach;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Acts go in, changes come out, and the lists that are worked out on the server. */
class SyncController extends Controller
{
    public function acts(Request $request, Desk $desk): JsonResponse
    {
        $acts = $request->validate(['acts' => 'required|array|min:1|max:50', 'acts.*.uuid' => 'required|uuid', 'acts.*.type' => 'required|string|max:40', 'acts.*.data' => 'present|array', 'acts.*.at' => 'nullable|date', 'acts.*.offline' => 'nullable|boolean'])['acts'];
        $all = $request->input('acts');
        Desk::$prefix = $request->attributes->get('login')->prefix;
        $done = [];
        foreach ($acts as $n => $act) {
            $act['data'] = $all[$n]['data'];
            $done[] = $desk->run($act);
        }
        $request->attributes->get('login')->update(['synced_at' => now()]);

        return response()->json(['done' => $done, 'rev' => Institute::whereKey(Tenant::id())->value('rev')]);
    }

    private static function staff(string ...$rights): Member
    {
        $m = Tenant::member();
        $m->isStaff() && ($rights === [] || collect($rights)->contains(fn (string $r): bool => $m->can($r))) || Reach::no();

        return $m;
    }

    public function feed(Request $request): JsonResponse
    {
        self::staff();

        return response()->json((new Feed)->page(max(0, (int) $request->query('since')), $request->query('at')));
    }

    /** Asked often, so it does next to nothing. */
    public function pulse(): JsonResponse
    {
        $m = Tenant::member();

        return response()->json(['rev' => (int) Institute::whereKey(Tenant::id())->value('rev'), 'news' => Push::where('member_id', $m->id)->where('created_at', '>=', now()->subDays(14))->max('id'), 'scope' => $m->isStaff() ? (new Feed)->scope() : null]);
    }

    /** The notifications of the last days, for the list in the app. */
    public function news(): JsonResponse
    {
        return response()->json(['news' => Push::where('member_id', Tenant::member()->id)->where('created_at', '>=', now()->subDays(30))->latest('id')->limit(80)->get(['id', 'event', 'title', 'body', 'link', 'created_at'])]);
    }

    /** For the app in the background of a phone. */
    public function fetch(): JsonResponse
    {
        return response()->json(['news' => Pusher::fetch(Tenant::member())]);
    }

    public function family(): JsonResponse
    {
        $m = Tenant::member();
        $m->isStaff() && Reach::no();

        return response()->json(FamilyView::all($m));
    }

    public function pay(Request $request): JsonResponse
    {
        $m = Tenant::member();
        $m->isStaff() && Reach::no();

        return response()->json(['url' => Gateway::start($m, $request->validate(['charges' => 'required|array|min:1|max:40', 'charges.*' => 'uuid'])['charges'])]);
    }

    public function solution(string $uuid): JsonResponse
    {
        $a = Attempt::with('paper')->where('uuid', $uuid)->where('state', 'done')->firstOrFail();
        Reach::student(Student::findOrFail($a->student_id));

        return response()->json(Exams::solved($a));
    }

    // ------------------------------------------------------------------ worked out here

    public function report(string $name, Request $request, Reports $reports): JsonResponse
    {
        self::staff();
        $q = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'month' => 'nullable|date_format:Y-m', 'year' => 'nullable|integer|between:2000,2100', 'group' => 'nullable|uuid', 'exam' => 'nullable|uuid', 'account' => 'nullable|string|max:60']);

        return response()->json($reports->make($name, array_filter($q, fn ($v): bool => $v !== null)));
    }

    public function morning(Reports $reports): JsonResponse
    {
        self::staff('reports', 'students', 'approve');

        return response()->json($reports->morning());
    }

    public function committee(Request $request, Reports $reports): JsonResponse
    {
        self::staff('reports');

        return response()->json($reports->committee($request->validate(['month' => 'required|date_format:Y-m'])['month']));
    }

    public function missing(string $exam): JsonResponse
    {
        self::staff('exams');

        return response()->json(['missing' => Grader::missing(Exam::need($exam))]);
    }

    public function weak(string $paper): JsonResponse
    {
        self::staff('exams', 'teach');

        return response()->json(Grader::weak(Paper::need($paper)));
    }

    /** All that is known of one student, on one page. */
    public function student(string $uuid): JsonResponse
    {
        $m = self::staff();
        $s = Reach::student(Student::need($uuid));

        return response()->json(['results' => Result::with('exam')->where('student_id', $s->id)->latest('id')->limit(20)->get()->map(fn (Result $r): array => FamilyView::result($r, true) + ['state' => $r->exam->state])->all(),
            'hifz' => Modules::has('hifz') ? Hifz::map($s) + ['week' => Hifz::week($s)] : null, 'pocket' => $m->can('hostel') || $m->can('fees') ? (int) Entry::where('kind', 'pocket')->where('party', $s->uuid)->sum('amount') : null,
            'week' => $this->week($s)]);
    }

    /** The week of a student in words, for the button that shares it with the guardian. */
    private function week(Student $s): string
    {
        $on = Enrolment::where('student_id', $s->id)->where('state', 'active')->get();
        [$there, $days] = [0, 0];
        foreach ($on as $e) {
            $p = Billing::presence($e, today()->subDays(6)->format('Y-m-d'), today()->format('Y-m-d'));
            $there += $p['there'];
            $days += $p['days'];
        }
        $n = fn (int|float $x): string => Money::digits((string) $x);
        $marks = Result::with('exam')->where('student_id', $s->id)->whereHas('exam', fn ($q) => $q->where('state', 'published')->where('published_at', '>=', now()->subDays(7)))->get()->map(fn (Result $r): string => $r->exam->name.' '.$n($r->total).'/'.$n($r->full))->implode(', ');
        $due = (int) Book::dues(null, $s->id)->sum();

        return implode(' ', array_filter(["উপস্থিত {$n($there)}/{$n($days)} দিন।", $marks ? "পরীক্ষা: $marks।" : null, $due > 0 ? 'বাকি '.Money::taka($due).'।' : null]));
    }

    /** Numbers of birth certificates and identity cards. Every look is written down. */
    public function sealed(string $who, string $uuid): JsonResponse
    {
        self::staff($who === 'student' ? 'students' : 'staff');
        $x = $who === 'student' ? Reach::student(Student::need($uuid)) : Member::need($uuid);
        Audits::note('sealed.view', $uuid, ['of' => $who]);

        return response()->json(['sealed' => $x->sealed ? json_decode(Crypt::decryptString($x->sealed), true) : (object) []]);
    }

    /** Messages of today: guardians who have no app, and nobody told them yet. */
    public function messages(): JsonResponse
    {
        self::staff('notice', 'fees', 'attend');
        $all = Push::with('member')->whereIn('state', ['none'])->whereNull('shared_at')->where('created_at', '>=', now()->subDays(3))->whereHas('member', fn ($q) => $q->where('role', 'guardian'))->latest('id')->limit(300)->get();
        $sent = Message::where('channel', 'share')->latest()->limit(60)->get(['event', 'address', 'body', 'created_at']);

        return response()->json(['waiting' => $all->map(fn (Push $p): array => ['id' => $p->id, 'event' => $p->event, 'name' => $p->member->name, 'phone' => $p->member->phone, 'body' => $p->body, 'student' => $p->student_id ? Student::find($p->student_id)?->uuid : null, 'at' => $p->created_at->toIso8601String()])->all(), 'sent' => $sent]);
    }

    /** Ready words for a student and an event, filled in with what counts now. */
    public function words(string $event, string $uuid): JsonResponse
    {
        self::staff('notice', 'fees', 'attend', 'teach', 'hifz');
        $s = Reach::student(Student::need($uuid));
        $dues = Book::dues(null, $s->id)->filter(fn (int $n): bool => $n > 0);
        $labels = Charge::whereIn('id', $dues->keys())->where('due_on', '<=', today()->addDays(10))->get();
        $body = match ($event) {
            'due' => Messenger::text('due', ['name' => $s->name, 'months' => $labels->pluck('label')->implode(', '), 'amount' => Money::taka((int) $dues->only($labels->modelKeys())->sum())]),
            'hifz' => Messenger::text('hifz', ['name' => $s->name, 'report' => Hifz::week($s)]),
            'weekly' => Messenger::text('weekly', ['name' => $s->name, 'report' => $this->week($s)]),
            'absent' => Messenger::text('absent', ['name' => $s->name, 'day' => Money::day(today())]),
            default => throw new Refused('NOT_FOUND', 'পাওয়া যায়নি।', 'Not found.', 404),
        };

        return response()->json(['body' => $body, 'phone' => $s->family?->phone]);
    }

    /** Who has seen a notice, and what they answered. */
    public function seen(string $uuid): JsonResponse
    {
        self::staff('notice', 'teach');
        $all = Seen::where('subject', $uuid)->latest('id')->get();
        $names = Member::whereIn('id', $all->pluck('member_id'))->pluck('name', 'id');
        $r = Record::byUuid($uuid);
        // Opinions are read without names, so people can be honest.
        $hide = $r?->kind === 'survey';
        $to = $r?->kind === 'notice' ? Notify::students($r->data['to'] ?? [])->pluck('family_id')->unique()->count() : null;

        return response()->json(['of' => $to, 'seen' => $all->map(fn (Seen $s): array => ['name' => $hide ? null : ($names[$s->member_id] ?? ''), 'at' => $s->created_at?->toIso8601String(), 'data' => $s->data])->all()]);
    }

    public function complaints(): JsonResponse
    {
        $m = self::staff();
        $all = Complaint::latest('id')->get()->filter(fn (Complaint $c): bool => in_array($m->uuid, $c->for, true) && $c->against_id !== $m->id);
        $all->isEmpty() || Audits::note('complaints.view');
        $steps = ComplaintStep::whereIn('complaint_id', $all->pluck('id'))->orderBy('id')->get()->groupBy('complaint_id');
        $names = Member::pluck('name', 'id');

        return response()->json(['complaints' => $all->map(fn (Complaint $c): array => ['uuid' => $c->uuid, 'kind' => $c->kind, 'body' => $c->body, 'about' => $c->about, 'against' => $names[$c->against_id] ?? null, 'by' => $names[$c->by_id] ?? null, 'contact' => $c->contact, 'at' => $c->created_at->toIso8601String(),
            'steps' => ($steps[$c->id] ?? collect())->map(fn ($s): array => ['by' => $names[$s->member_id] ?? 'অভিযোগকারী', 'state' => $s->state, 'body' => $s->body, 'at' => $s->created_at->toIso8601String()])->values()])->values()]);
    }

    // ------------------------------------------------------------------ for the owner

    public function audits(Request $request): JsonResponse
    {
        self::staff('settings');
        $names = Member::pluck('name', 'id');

        return response()->json(['audits' => Audit::when($request->query('before'), fn ($q, $b) => $q->where('id', '<', (int) $b))->latest('id')->limit(100)->get()->map(fn (Audit $a): array => ['id' => $a->id, 'by' => $names[$a->member_id] ?? 'সিস্টেম', 'action' => $a->action, 'details' => $a->details, 'at' => $a->created_at->toIso8601String()])]);
    }

    /** Who is signed in where. A lost phone is put out here and forgets everything the next time it asks. */
    public function logins(): JsonResponse
    {
        self::staff('staff');

        return response()->json(['logins' => Login::with('member')->where('expires_at', '>', now())->whereHas('member', fn ($q) => $q->whereIn('role', Member::STAFF))->latest('seen_at')->get()->map(fn (Login $l): array => ['id' => $l->id, 'name' => $l->member->name, 'role' => $l->member->role, 'app' => $l->app, 'agent' => $l->agent, 'prefix' => $l->prefix, 'seen' => $l->seen_at?->toIso8601String(), 'synced' => $l->synced_at?->toIso8601String()])]);
    }

    public function drop(int $id): JsonResponse
    {
        $m = self::staff('staff');
        $l = Login::with('member')->findOrFail($id);
        $l->member->role === 'owner' && $m->role !== 'owner' && Reach::no();
        Audits::note('login.drop', $l->member->uuid, ['agent' => $l->agent]);
        $l->delete();

        return response()->json(['ok' => true]);
    }

    private const EXPORT = ['branches', 'families', 'students', 'members', 'groups', 'subjects', 'enrolments', 'sheets', 'staff_days', 'charges', 'changes', 'receipts', 'pays', 'entries', 'shares', 'moves', 'lessons', 'exams', 'papers', 'results', 'attempts', 'recites', 'meals', 'records', 'documents'];

    /** All data of the institute, table by table, also after the package has ended. */
    public function export(string $table, Request $request): JsonResponse
    {
        $m = self::staff();
        $m->role === 'owner' && in_array($table, self::EXPORT, true) || Reach::no();
        $after = (int) $request->query('after');
        $after === 0 && $table === self::EXPORT[0] && Audits::note('data.export');
        $rows = DB::table($table)->where('institute_id', Tenant::id())->where('id', '>', $after)->orderBy('id')->limit(1000)->get();

        return response()->json(['tables' => self::EXPORT, 'rows' => $rows->map(fn ($r): array => array_diff_key((array) $r, ['institute_id' => 1, 'pin' => 1, 'sealed' => 1, 'pin_misses' => 1, 'pin_locked_until' => 1, 'hub_user_id' => 1, 'token' => 1, 'rev' => 1])), 'next' => $rows->count() === 1000 ? $rows->last()->id : null]);
    }
}
