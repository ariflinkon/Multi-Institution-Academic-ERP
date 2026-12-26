<?php

namespace App\Services;

use App\Models\Approval;
use App\Models\Attempt;
use App\Models\Branch;
use App\Models\Charge;
use App\Models\Conflict;
use App\Models\Document;
use App\Models\Enrolment;
use App\Models\Entry;
use App\Models\Exam;
use App\Models\Family;
use App\Models\Group;
use App\Models\Institute;
use App\Models\Lesson;
use App\Models\Meal;
use App\Models\Member;
use App\Models\Move;
use App\Models\Paper;
use App\Models\Pay;
use App\Models\Receipt;
use App\Models\Recite;
use App\Models\Record;
use App\Models\Result;
use App\Models\Share;
use App\Models\Sheet;
use App\Models\StaffDay;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Talk;
use App\Support\Kinds;
use App\Support\Reach;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a phone or browser of the staff keeps: only the rows this person works with, and after the first time only what changed. Guardians and
 * students never get this feed; they have App\Services\FamilyView. What somebody may not see is not in the answer at all.
 */
class Feed
{
    private const PAGE = 1500;

    /** Columns that hold the number of another row, and what the phone calls them. */
    private const LINKS = ['student_id' => ['student', 'students'], 'family_id' => ['family', 'families'], 'group_id' => ['group', 'groups'], 'enrolment_id' => ['enrolment', 'enrolments'], 'member_id' => ['member', 'members'], 'teacher_id' => ['teacher', 'members'], 'branch_id' => ['branch', 'branches'], 'subject_id' => ['subject', 'subjects'], 'exam_id' => ['exam', 'exams'], 'paper_id' => ['paper', 'papers'], 'receipt_id' => ['receipt', 'receipts'], 'charge_id' => ['charge', 'charges'], 'undoes_id' => ['undoes', 'entries'], 'cancels_id' => ['cancels', 'receipts']];

    /** @var array<string, array<int, string>> */
    private array $names = [];

    private Member $me;

    /** @var list<int>|null */
    private ?array $groups;

    public function __construct()
    {
        $this->me = Tenant::member();
        $this->groups = Reach::groups($this->me);
    }

    /** When this changes, the phone throws its copy away and starts again: another right, another group, another part. */
    public function scope(): string
    {
        $i = Tenant::institute();
        $rights = array_values(array_filter(array_keys(Member::RIGHTS), fn (string $r): bool => $this->me->can($r)));

        return substr(hash('sha256', json_encode([$this->me->uuid, $this->me->role, $rights, $this->groups, Tenant::seen(), $i->kinds, $i->setting('modules'), 1])), 0, 16);
    }

    /** @return array<string, array{0: Builder, 1?: bool}|null> table => what this person gets of it */
    private function tables(): array
    {
        $can = fn (string ...$r): bool => collect($r)->contains(fn (string $x): bool => $this->me->can($x));
        $all = $this->groups === null;
        $mine = fn (Builder $q, string $c = 'group_id'): Builder => $all ? $q : $q->whereIn($c, $this->groups);
        $people = Enrolment::when(! $all, fn ($q) => $q->whereIn('group_id', $this->groups))->select('student_id');
        $branch = Tenant::seen();
        $own = fn (Builder $q, string $c = 'student_id'): Builder => $all ? $q : $q->whereIn($c, $people);
        // The driver, the collector and the librarian work with names, not with fees.
        $since = fn (int $days): string => today()->subDays($days)->format('Y-m-d');
        $teaches = $can('teach', 'exams', 'attend', 'hifz');
        $names = $can('students', 'attend', 'teach', 'hifz', 'fees', 'gate', 'hostel', 'library', 'transport', 'exams');

        return [
            'branches' => Branch::query(),
            'members' => Member::whereIn('role', Member::STAFF)->when(! $can('staff', 'students', 'fees', 'money', 'notice', 'attend', 'teach'), fn ($q) => $q->whereKey($this->me->id)),
            'guardians' => $can('students', 'staff') ? Member::whereIn('role', ['guardian', 'student'])->when($branch, fn ($q) => $q->where('branch_id', $branch)) : null,
            'groups' => $mine(Group::query(), 'id'),
            'subjects' => $teaches || $can('settings') ? $mine(Subject::query()) : null,
            'families' => $names ? ($all && $branch === null ? Family::query() : Family::whereIn('id', Student::whereIn('id', $people)->orWhere(fn ($q) => $all ? $q->where('branch_id', $branch) : $q->whereRaw('1=0'))->select('family_id'))) : null,
            'students' => $names ? ($all ? Student::when($branch, fn ($q) => $q->where('branch_id', $branch)) : Student::whereIn('id', $people)) : null,
            'enrolments' => $names ? $mine(Enrolment::query()) : null,
            'sheets' => $can('attend', 'students', 'reports') ? $mine(Sheet::where('day', '>=', $since(70))) : ($can('transport') ? Sheet::where('day', '>=', $since(7))->where('slot', 'like', 'bus:%') : null),
            'staff_days' => StaffDay::where('day', '>=', $since(62))->when(! $can('staff', 'settings'), fn ($q) => $q->where('member_id', $this->me->id)),
            'charges' => $can('fees') ? $mine(Charge::query()) : null,
            'receipts' => $can('fees', 'money', 'donate') ? Receipt::where('day', '>=', $since(120))->when($branch, fn ($q) => $q->where('branch_id', $branch))->when(! $can('fees', 'money'), fn ($q) => $q->where('member_id', $this->me->id)) : null,
            'entries' => $can('money') ? Entry::where('day', '>=', $since(120))->when($branch, fn ($q) => $q->where('branch_id', $branch)) : ($can('fees', 'donate', 'hostel') ? Entry::where('day', '>=', $since(40))->where('member_id', $this->me->id) : null),
            'shares' => Share::where('created_at', '>=', $since(400))->when(! $can('money'), fn ($q) => $q->where('member_id', $this->me->id)),
            'moves' => $can('store', 'hostel') ? Move::where('day', '>=', $since(400))->when($branch, fn ($q) => $q->where('branch_id', $branch)) : null,
            'lessons' => $teaches || $can('settings') ? $mine(Lesson::where('day', '>=', $since(70))) : null,
            'exams' => $teaches ? Exam::query() : null,
            'papers' => $teaches ? $mine(Paper::query()) : null,
            'results' => $teaches || $can('students') ? $mine(Result::where('updated_at', '>=', $since(400))) : null,
            'attempts' => $teaches ? $own(Attempt::where('created_at', '>=', $since(200))) : null,
            'recites' => $can('hifz') ? $own(Recite::where('day', '>=', $since(1200))) : null,
            'meals' => $can('hostel') ? Meal::where('day', '>=', $since(35)) : null,
            'records' => Record::whereIn('kind', $this->kinds())->when($branch, fn ($q) => $q->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branch)))->where(fn ($q) => $this->window($q))->when(! $all, fn ($q) => $q->where(fn ($q) => $q->whereNull('student_id')->orWhereIn('student_id', $people))->where(fn ($q) => $q->whereNull('group_id')->orWhereIn('group_id', $this->groups))),
            'talks' => $can('approve', 'teach', 'notice') ? Talk::where('created_at', '>=', $since(120))->when(! $all, fn ($q) => $q->where(fn ($q) => $q->whereIn('student_id', $people)->orWhereIn('group_id', $this->groups))) : null,
            'documents' => $can('students') ? Document::query() : null,
            'approvals' => $can('approve') ? Approval::where('created_at', '>=', $since(120)) : Approval::where('member_id', $this->me->id)->where('created_at', '>=', $since(60)),
            'conflicts' => $can('approve', 'fees') ? Conflict::where(fn ($q) => $q->whereNull('fixed_at')->orWhere('fixed_at', '>=', $since(30))) : Conflict::where('member_id', $this->me->id)->whereNull('fixed_at'),
        ];
    }

    /** @return list<string> */
    private function kinds(): array
    {
        return array_values(array_filter(Kinds::names(), fn (string $k): bool => Kinds::mayRead($this->me, $k) || (Kinds::is($k) && (Kinds::readsOwn($k) || Kinds::mayWrite($this->me, $k)))));
    }

    /** Old lines of the daily registers stay on the server. Somebody without the right sees only what is about them. */
    private function window(Builder $q): void
    {
        foreach (collect($this->kinds())->groupBy(fn (string $k): string => (Kinds::days($k) ?? '').(Kinds::readsOwn($k) && ! Kinds::mayRead($this->me, $k) ? 'own' : '')) as $key => $kinds) {
            $days = (int) $key;
            $q->orWhere(fn ($q) => $q->whereIn('kind', $kinds)->when($days > 0, fn ($q) => $q->where(fn ($q) => $q->whereNull('day')->orWhere('day', '>=', today()->subDays($days))))->when(str_ends_with((string) $key, 'own'), fn ($q) => $q->where('ref', $this->me->uuid)));
        }
    }

    /**
     * One portion. `since` is the number of the last change the phone has; `at` is where the portion before ended ("table:id:upto").
     *
     * @return array<string, mixed>
     */
    public function page(int $since, ?string $at): array
    {
        $tables = $this->tables();
        $names = array_keys($tables);
        [$n, $after, $upto] = $at !== null && preg_match('/^(\d+):(\d+):(\d+)$/', $at, $m) ? [(int) $m[1], (int) $m[2], (int) $m[3]] : [0, 0, (int) Institute::whereKey(Tenant::id())->value('rev')];
        $rows = [];
        $room = self::PAGE;
        for (; $n < count($names) && $room > 0; $n++, $after = 0) {
            $q = $tables[$names[$n]];
            if ($q === null) {
                continue;
            }
            $table = $q->getModel()->getTable();
            $q = clone $q;
            if ($names[$n] === 'charges') {
                // A bill that is paid or made cheaper has changed, though its own row never does.
                $q->when($since > 0, fn ($q) => $q->where(fn ($q) => $q->where('charges.rev', '>', $since)->orWhereIn('charges.id', DB::table('pays')->where('institute_id', Tenant::id())->where('rev', '>', $since)->whereNotNull('charge_id')->select('charge_id'))->orWhereIn('charges.id', DB::table('changes')->where('institute_id', Tenant::id())->where('rev', '>', $since)->select('charge_id'))));
                // The first time only what is owed, or was billed in the last year.
                $since > 0 || $q->where(fn ($q) => $q->where('charges.created_at', '>=', today()->subDays(400))->orWhereIn('charges.id', Book::open()));
            } else {
                $q->whereBetween("$table.rev", [$since + 1, max($since + 1, $upto)]);
            }
            // The first time nobody needs what is finished.
            if ($since === 0 && in_array($names[$n], ['conflicts', 'approvals'], true)) {
                $q->where($names[$n] === 'approvals' ? 'state' : 'fixed_at', $names[$n] === 'approvals' ? 'waiting' : null);
            }
            $some = $q->where("$table.id", '>', $after)->orderBy("$table.id")->limit($room + 1)->get();
            $more = $some->count() > $room;
            $some = $some->take($room);
            $some->isEmpty() || $rows[$names[$n]] = $this->rows($names[$n], $some);
            $room -= $some->count();
            if ($more) {
                $after = $some->last()->id;
                break;
            }
        }
        $next = $n < count($names) ? "$n:$after:$upto" : null;

        return ['rows' => $rows, 'next' => $next, 'rev' => $upto, 'scope' => $this->scope()];
    }

    /** @param Collection<int, Model> $some @return list<array<string, mixed>> */
    private function rows(string $name, Collection $some): array
    {
        $extra = match ($name) {
            'charges' => ['dues' => Book::dues($some->modelKeys())],
            'receipts' => ['lines' => Pay::with([])->whereIn('receipt_id', $some->modelKeys())->get()->groupBy('receipt_id')],
            default => [],
        };
        if ($name === 'receipts') {
            $extra['labels'] = Charge::whereIn('id', $extra['lines']->flatten()->pluck('charge_id')->filter()->unique())->pluck('label', 'id');
            $extra['back'] = Receipt::whereIn('cancels_id', $some->modelKeys())->pluck('uuid', 'cancels_id');
        }
        foreach (self::LINKS as $c => [, $table]) {
            $ids = $some->pluck($c)->filter()->unique()->diff(array_keys($this->names[$table] ?? []));
            $ids->isEmpty() || $this->names[$table] = ($this->names[$table] ?? []) + DB::table($table)->whereIn('id', $ids)->pluck('uuid', 'id')->all();
        }

        return $some->map(function ($r) use ($name, $extra): array {
            $a = $r->toArray();
            foreach (self::LINKS as $c => [$as, $table]) {
                if (array_key_exists($c, $a)) {
                    $a[$as] = $a[$c] === null ? null : ($this->names[$table][$a[$c]] ?? null);
                    unset($a[$c]);
                }
            }
            unset($a['id'], $a['institute_id'], $a['updated_at'], $a['pin_misses'], $a['pin_locked_until'], $a['hub_user_id']);
            in_array($name, ['receipts', 'talks', 'conflicts', 'approvals', 'entries'], true) || $a = array_diff_key($a, ['created_at' => 1]);

            return $this->shape($name, $r, $a, $extra);
        })->values()->all();
    }

    /** What is worked out for a row, and what is taken out for this person. @param array<string, mixed> $a @param array<string, mixed> $extra @return array<string, mixed> */
    private function shape(string $name, $r, array $a, array $extra): array
    {
        $can = $this->me->can(...);
        switch ($name) {
            case 'members':
                if (! $can('staff') && ! $can('money') && $r->id !== $this->me->id) {
                    $a = array_intersect_key($a, array_flip(['uuid', 'rev', 'name', 'role', 'branch', 'is_active', 'staff_no'])) + ['data' => array_intersect_key($a['data'] ?? [], ['title' => 1, 'photo' => 1])];
                }
                $a['has_pin'] = $r->pin !== null;
                $a['sealed_kept'] = $r->sealed !== null;
                break;
            case 'guardians':
                $a = array_intersect_key($a, array_flip(['uuid', 'rev', 'name', 'role', 'phone', 'family', 'student', 'is_active', 'pin_first'])) + ['has_pin' => $r->pin !== null];
                break;
            case 'students':
                unset($a['data']['pickup_pin']);
                $a['sealed_kept'] = $r->sealed !== null;
                $a['ahead'] = $can('fees') ? Book::advance($r->id) : null;
                break;
            case 'families':
                // A teacher can call a guardian, but does not need the address.
                $can('students') || $can('fees') || $can('hostel') || $can('transport') || $a = array_diff_key($a, ['address' => 1]);
                break;
            case 'enrolments':
                $can('fees') || $can('students') || $a = array_diff_key($a, ['fee' => 1]);
                break;
            case 'groups':
                $can('fees') || $can('settings') || $can('leads') || $can('students') || $a = array_diff_key($a, ['fees' => 1]);
                break;
            case 'charges':
                $a['due'] = $extra['dues'][$r->id] ?? 0;
                break;
            case 'receipts':
                $a['lines'] = ($extra['lines'][$r->id] ?? collect())->groupBy('charge_id')->map(fn (Collection $p, $c): array => ['label' => $c ? $extra['labels'][$c] ?? '' : 'অগ্রিম', 'amount' => (int) $p->sum('amount'), 'student' => $this->studentUuid($p->first()->student_id)])->filter(fn (array $l): bool => $l['amount'] !== 0)->values()->all();
                $a['cancelled'] = $extra['back'][$r->id] ?? null;
                break;
            case 'results':
                $a['pin'] = $can('exams') || $can('students') ? $a['pin'] : null;
                break;
            case 'records':
                $r->kind === 'blocked' && ! $can('blocked') && $a['data'] = [];
                break;
            case 'talks':
                $a['by'] = $this->names['members'][$r->member_id] ?? null;
                $a['by_name'] = Member::find($r->member_id)?->name;
                break;
        }

        return $a;
    }

    private function studentUuid(int $id): ?string
    {
        return $this->names['students'][$id] ??= Student::whereKey($id)->value('uuid');
    }
}
