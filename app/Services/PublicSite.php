<?php

namespace App\Services;

use App\Models\Enrolment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Institute;
use App\Models\Member;
use App\Models\Record;
use App\Models\Result;
use App\Models\Student;
use App\Support\Defaults;
use App\Support\Modules;
use App\Support\Tenant;
use Illuminate\Support\Facades\Cache;

/** The website of an institute. Only what the institute put on it; never a phone, address, birthday or picture of a child without written consent. */
class PublicSite
{
    /** @return array<string, mixed>|null */
    public static function page(Institute $i): ?array
    {
        if (! Modules::has('site') || ! ($i->setting('site')['on'] ?? false)) {
            return null;
        }

        return Cache::remember('site:'.$i->id, 600, fn (): array => self::make($i));
    }

    /** @return array<string, mixed> */
    private static function make(Institute $i): array
    {
        $site = array_replace(Defaults::settings($i)['site'], (array) $i->setting('site'));
        $of = fn (string $kind) => Record::where('kind', $kind)->where('is_active', true)->latest('id')->get();
        $coaching = $i->hasFamily('coaching');
        $names = Member::whereIn('role', Member::STAFF)->pluck('name', 'id');
        $batches = $coaching ? Group::where('kind', 'batch')->where('state', 'active')->orderBy('starts_on')->get() : collect();
        $taken = Enrolment::whereIn('group_id', $batches->pluck('id'))->whereIn('state', ['active', 'paused'])->selectRaw('group_id, count(*) as n')->groupBy('group_id')->pluck('n', 'group_id');

        return [
            'about' => $site['about'], 'head_word' => $site['head_word'], 'map' => $site['map'], 'facebook' => $site['facebook'], 'youtube' => $site['youtube'],
            'admission' => (bool) $site['admission'], 'result' => (bool) $site['result'] && Modules::has('exams'), 'safety' => Modules::has('safety'),
            'groups' => Group::whereIn('kind', ['class', 'jamat', 'hifz'])->where('state', 'active')->orderBy('sort')->get()->map(fn (Group $g): array => ['uuid' => $g->uuid, 'name' => trim("$g->name $g->section")])->all(),
            'notices' => $of('notice')->filter(fn (Record $r): bool => (bool) ($r->data['site'] ?? false))->take(20)->map(fn (Record $r): array => ['title' => $r->data['title'], 'body' => $r->data['body'], 'day' => $r->day->format('Y-m-d')])->values()->all(),
            'teachers' => Member::whereIn('role', ['head', 'teacher'])->where('is_active', true)->get()->filter(fn (Member $m): bool => (bool) ($m->data['site'] ?? false))->map(fn (Member $m): array => ['name' => $m->name, 'title' => $m->data['title'] ?? null, 'degree' => $m->data['degree'] ?? null, 'photo' => $m->data['photo'] ?? null])->values()->all(),
            'gallery' => $of('gallery')->filter(self::allowed(...))->take(40)->map(fn (Record $r): array => ['title' => $r->data['title'], 'file' => $r->data['file']])->values()->all(),
            'success' => $of('success')->map(function (Record $r): ?array {
                $s = Student::byUuid($r->data['student']);

                // A consent that was taken back counts at once.
                return isset($s?->consents['result']) ? ['name' => $s->name, 'text' => $r->data['text'], 'year' => $r->data['year'], 'photo' => isset($s->consents['photo']) ? $s->photo : null] : null;
            })->filter()->values()->all(),
            'courses' => $coaching ? $of('course')->filter(fn (Record $r): bool => (bool) ($r->data['public'] ?? false))->map(fn (Record $r): array => ['uuid' => $r->uuid, 'name' => $r->data['name'], 'type' => $r->data['type'], 'fee' => $r->data['fee'] ?? null, 'months' => $r->data['months'] ?? null, 'about' => $r->data['about'] ?? null,
                'batches' => $batches->where('course', $r->uuid)->map(fn (Group $g): array => ['uuid' => $g->uuid, 'name' => $g->name, 'times' => array_map(fn (array $t): array => ['day' => $t['day'], 'from' => $t['from'], 'to' => $t['to']], $g->times ?? []), 'teacher' => $names[$g->teacher_id] ?? null, 'starts_on' => $g->starts_on?->format('Y-m-d'), 'free' => $g->seats ? max(0, $g->seats - ($taken[$g->id] ?? 0)) : null])->values()->all()])->values()->all() : [],
            'exams' => Exam::where('state', 'published')->latest('published_at')->limit(12)->get()->map(fn (Exam $e): array => ['uuid' => $e->uuid, 'name' => $e->name, 'groups' => Group::whereIn('uuid', $e->data['groups'])->get()->map(fn (Group $g): array => ['uuid' => $g->uuid, 'name' => trim("$g->name $g->section")])->all()])->all(),
        ];
    }

    private static function allowed(Record $r): bool
    {
        return Student::whereIn('uuid', $r->data['students'] ?? [])->get()->every(fn (Student $s): bool => isset($s->consents['photo']));
    }

    /** Whether a picture stands on the website. @return bool */
    public static function shows(string $file): bool
    {
        $p = self::page(Tenant::institute());

        return $p !== null && in_array($file, [...array_column($p['gallery'], 'file'), ...array_column($p['teachers'], 'photo'), ...array_column($p['success'], 'photo')], true);
    }

    /** One result by class, roll and the secret PIN. Names cannot be searched, and the page does not say one. @return array<string, mixed>|null */
    public static function result(string $exam, string $group, int $roll, string $pin): ?array
    {
        $i = Tenant::id();
        // On the day of the results everybody comes at once: the whole list is worked out one time and then read from the cache.
        $all = Cache::remember("result:$exam:$group", 3600, function () use ($exam, $group): array {
            $e = Exam::byUuid($exam);
            $g = Group::byUuid($group);
            if ($e?->state !== 'published' || $g === null) {
                return [];
            }
            $show = (bool) Tenant::institute()->setting('show_place');

            return Result::with('exam')->where('exam_id', $e->id)->where('group_id', $g->id)->get()->mapWithKeys(fn ($r): array => [(int) $r->data['roll'] => ['pin' => $r->pin, 'institute' => Tenant::id()] + array_diff_key(FamilyView::result($r, $show), ['uuid' => 1])])->all();
        });
        $r = $all[$roll] ?? null;

        return $r !== null && $r['institute'] === $i && hash_equals((string) $r['pin'], $pin) ? array_diff_key($r, ['pin' => 1, 'institute' => 1]) : null;
    }
}
