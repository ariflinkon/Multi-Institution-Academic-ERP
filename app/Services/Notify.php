<?php

namespace App\Services;

use App\Models\Enrolment;
use App\Models\Group;
use App\Models\Member;
use App\Models\Push;
use App\Models\Student;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Support\Collection;

/**
 * Notifications of the app. They cost nothing, so they are on. The cron sends them in small portions (App\Services\Pusher). Whoever has no app
 * appears in "Messages of today", where the office shares the same words by WhatsApp or SMS from its own phone.
 */
class Notify
{
    /** To the guardians of a child. @param array<string, string> $values */
    public static function family(Student $s, string $event, string $title, array $values, string $link, string $ref, bool $money = false): void
    {
        $body = Messenger::text($event, $values + ['name' => $s->name]);
        $people = Member::where('is_active', true)->where(fn ($q) => $q->where(fn ($q) => $q->where('role', 'guardian')->where('family_id', $s->family_id))
            // A grown-up student hears it too, and of money only a grown-up hears.
            ->when((! $money && ! in_array($event, ['due', 'paid'], true)) || self::adult($s), fn ($q) => $q->orWhere(fn ($q) => $q->where('role', 'student')->where('student_id', $s->id))))->get();
        self::write($people, $event, $title, $body, $link, $ref, $s->id);
        foreach ($people->where('role', 'guardian')->take(1) as $m) {
            app(Messenger::class)->auto($event, $m->phone, $values + ['name' => $s->name], $ref);
        }
    }

    public static function adult(Student $s): bool
    {
        return $s->born_on !== null && $s->born_on->lte(now()->subYears(18));
    }

    /** To everybody who has this right. */
    public static function staff(string $event, string $title, string $body, string $link, string $ref, string $right = 'approve'): void
    {
        $me = Tenant::member()?->id;
        self::write(Member::where('is_active', true)->whereIn('role', Member::STAFF)->get()->filter(fn (Member $m): bool => $m->id !== $me && $m->can($right)), $event, $title, $body, $link, $ref);
    }

    /** @param Collection<int, Member> $people */
    public static function write(Collection $people, string $event, string $title, string $body, string $link, string $ref, ?int $student = null): void
    {
        foreach ($people->chunk(300) as $some) {
            Push::insertOrIgnore($some->map(fn (Member $m): array => ['institute_id' => Tenant::id(), 'member_id' => $m->id, 'event' => $event, 'title' => mb_substr($title, 0, 150), 'body' => mb_substr($body, 0, 390), 'link' => $link, 'ref' => mb_substr($ref, 0, 100), 'student_id' => $student, 'created_at' => now(), 'updated_at' => now()])->values()->all());
        }
    }

    /** Everybody a notice is for. @param array<string, mixed> $to @return Collection<int, Student> */
    public static function students(array $to): Collection
    {
        $type = $to['type'] ?? 'all';
        $q = Student::whereIn('state', ['active']);
        if ($type === 'groups') {
            $q->whereIn('id', Enrolment::whereIn('state', ['active', 'paused'])->whereIn('group_id', Group::whereIn('uuid', $to['ids'] ?? [])->select('id'))->select('student_id'));
        } elseif ($type === 'students') {
            $q->whereIn('uuid', $to['ids'] ?? []);
        } elseif ($type === 'due') {
            $q->whereIn('id', Book::owing()->keys());
        } elseif ($type === 'staff') {
            $q->whereRaw('1 = 0');
        }

        return $q->get();
    }

    public static function money(int $paisa): string
    {
        return Money::taka($paisa);
    }
}
