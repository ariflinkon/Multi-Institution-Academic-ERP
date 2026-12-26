<?php

namespace App\Support;

use App\Exceptions\Refused;
use App\Models\Enrolment;
use App\Models\Group;
use App\Models\Member;
use App\Models\Record;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Support\Collection;

/** Whose data somebody may reach. A teacher reaches the groups they teach; a guardian their own children; a student themselves. */
class Reach
{
    /** null: every group (of the branch). @return list<int>|null */
    public static function groups(?Member $m = null): ?array
    {
        $m ??= Tenant::member();
        if ($m === null || ($m->isStaff() && $m->seesAll())) {
            $branch = Tenant::seen();

            return $branch === null ? null : Group::where('branch_id', $branch)->pluck('id')->all();
        }
        if ($m->isStaff()) {
            $slots = Record::where('kind', 'slot')->where('is_active', true)->where('data->member', $m->uuid)->pluck('group_id');
            $covers = Record::where('kind', 'cover')->where('is_active', true)->where('day', '>=', today()->subDays(1))->where('data->member', $m->uuid)->get()->map(fn (Record $r) => Record::byUuid($r->data['slot'])?->group_id);
            $times = Group::whereNotNull('times')->get(['id', 'times'])->filter(fn (Group $g): bool => in_array($m->uuid, array_column($g->times ?? [], 'teacher'), true))->pluck('id');

            return Group::where('teacher_id', $m->id)->pluck('id')->merge(Subject::where('teacher_id', $m->id)->where('is_active', true)->pluck('group_id'))->merge($slots)->merge($covers)->merge($times)->filter()->unique()->map(intval(...))->values()->all();
        }

        return Enrolment::whereIn('student_id', self::children($m)->modelKeys())->whereIn('state', ['active', 'paused', 'waiting', 'done'])->pluck('group_id')->unique()->values()->all();
    }

    public static function group(Group $g): Group
    {
        $all = self::groups();
        $all === null || in_array($g->id, $all, true) || self::no();

        return $g;
    }

    public static function student(Student $s): Student
    {
        $m = Tenant::member();
        if ($m === null) {
            return $s;
        }
        if (! $m->isStaff()) {
            self::children($m)->contains('id', $s->id) || self::no();

            return $s;
        }
        $all = self::groups($m);
        $all === null || (Tenant::seen() !== null && $m->seesAll() && $s->branch_id === Tenant::seen()) || Enrolment::where('student_id', $s->id)->whereIn('group_id', $all)->exists() || self::no();

        return $s;
    }

    /** @return Collection<int, Student>|\Illuminate\Database\Eloquent\Collection<int, Student> */
    public static function children(Member $m): Collection
    {
        return match ($m->role) {
            'guardian' => Student::where('family_id', $m->family_id)->where('state', '!=', 'gone')->orderBy('born_on')->get(),
            'student' => Student::whereKey($m->student_id)->get(),
            default => Student::whereRaw('1 = 0')->get(),
        };
    }

    public static function no(): never
    {
        throw new Refused('NOT_ALLOWED', 'এই তথ্য দেখার বা বদলানোর অনুমতি আপনার নেই।', 'You are not allowed to see or change this.', 403);
    }
}
