<?php

namespace Tests;

use App\Models\Institute;
use App\Models\Member;
use App\Services\Desk;
use App\Services\Doors;
use App\Services\Setup;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as Base;
use Illuminate\Support\Str;

abstract class TestCase extends Base
{
    use RefreshDatabase;

    private static int $people = 100;

    /** An institute with a package that runs, looked at by its owner. @param list<string> $kinds */
    protected function open(array $kinds, string $name = 'নমুনা প্রতিষ্ঠান'): Institute
    {
        $i = app(Setup::class)->open($name, ['id' => ++self::$people, 'name' => 'নমুনা মালিক', 'phone' => '0170000'.self::$people.'0'], $kinds, ['access' => ['status' => 'active', 'entitlements' => ['platforms' => ['web', 'android'], 'max_students' => null, 'max_users' => null, 'max_devices' => null, 'max_branches' => null, 'storage_gb' => null]], 'access_checked_at' => now()]);
        $this->as($i, fn () => Member::where('role', 'owner')->first());

        return $i->refresh();
    }

    protected function as(Institute $i, Member|callable|null $who = null): ?Member
    {
        Tenant::use($i->refresh());
        $m = is_callable($who) ? $who() : $who;
        Tenant::use($i, $m);

        return $m;
    }

    /** Does something the way the app does. @param array<string, mixed> $data @return array<string, mixed> */
    protected function act(string $type, array $data, array $more = []): array
    {
        $r = app(Desk::class)->run(['uuid' => self::id(), 'type' => $type, 'data' => $data, 'at' => now()->toIso8601String()] + $more);
        $this->assertTrue($r['ok'], $type.': '.json_encode($r['error'] ?? null, JSON_UNESCAPED_UNICODE));

        return $r['result'] ?? [];
    }

    protected function refused(string $code, string $type, array $data): void
    {
        $r = app(Desk::class)->run(['uuid' => self::id(), 'type' => $type, 'data' => $data, 'at' => now()->toIso8601String()]);
        $this->assertFalse($r['ok'], "$type should have been refused");
        $this->assertSame($code, $r['error']['code']);
    }

    /** Headers of somebody who is signed in. @return array<string, string> */
    protected function key(Institute $i, Member $m): array
    {
        $this->as($i, $m);
        [, $key] = app(Doors::class)->open($m, request(), true);
        Tenant::use(null);

        return ['Authorization' => "Bearer $key", 'X-Academy' => '1', 'Accept' => 'application/json'];
    }

    protected static function id(): string
    {
        return (string) Str::uuid();
    }

    /** @param list<array<string, mixed>> $joins */
    protected function student(string $name, string $phone, array $joins = [], array $more = []): string
    {
        return $this->act('student.save', $more + ['uuid' => self::id(), 'name' => $name, 'guardian' => 'নমুনা অভিভাবক', 'phone' => $phone, 'joins' => $joins])['student'];
    }
}
