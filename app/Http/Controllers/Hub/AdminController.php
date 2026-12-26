<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Models\Institute;
use App\Models\Login;
use App\Models\Member;
use App\Services\Hub;
use App\Support\Defaults;
use App\Support\Phone;
use App\Support\Platform;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The other pages of the admin of the website: overview, customers and settings. It never shows the accounts of a customer. */
class AdminController extends Controller
{
    private static function state(Institute $b): string
    {
        return match (true) {
            $b->suspended_reason !== null => 'suspended',
            ($b->access['status'] ?? null) === 'grace' => 'grace',
            ($b->access['status'] ?? null) === 'active' => ($b->access['trial'] ?? false) ? 'trial' : 'active',
            default => 'read_only',
        };
    }

    public function overview(): JsonResponse
    {
        $all = Institute::whereNotNull('hub_user_id')->get();
        $since = today()->subDays(13);
        $of = fn (string $table, string $column) => DB::table($table)->where($column, '>=', $since)->selectRaw("date($column) as day, count(*) as n")->groupByRaw("date($column)")->pluck('n', 'day');
        [$new, $acts] = [$of('institutes', 'created_at'), $of('ops', 'created_at')];
        $active = $all->filter(fn (Institute $b): bool => (bool) $b->active_at?->gt(now()->subDays(7)))->count();
        $kinds = $all->flatMap(fn (Institute $b): array => $b->families())->countBy();
        $jobs = DB::table('failed_jobs')->count();
        $failed = DB::table('messages')->where('state', 'failed')->where('created_at', '>=', now()->subDay())->count();

        return response()->json(['states' => $all->countBy(fn (Institute $b): string => self::state($b)), 'facts' => [
            ['Institutes', $all->count(), "$active opened it in the last 7 days", null], ['Kindergartens, schools, madrasas, coaching centres', implode(', ', array_map(fn (string $f): int => $kinds[$f] ?? 0, config('academy.families'))), null, null],
            ['Students', DB::table('students')->where('state', 'active')->count(), null, null], ['Entries today', DB::table('ops')->where('created_at', '>=', today())->count(), null, null],
            ['Notifications, last 14 days', DB::table('pushes')->where('state', 'sent')->where('created_at', '>=', $since)->count(), null, null], ['Files kept', round(DB::table('files')->sum('bytes') / 1048576).' MB', null, null],
        ], 'daily' => ['columns' => ['Day', 'New institutes', 'Entries'], 'rows' => collect(range(13, 0))->map(fn (int $n): array => [$day = today()->subDays($n)->format('Y-m-d'), (int) ($new[$day] ?? 0), (int) ($acts[$day] ?? 0)])->all()],
            'missing' => filled(Platform::rule('support_whatsapp')) ? [] : ['There is no number for support yet (page Settings).'],
            'alarms' => array_values(array_filter([$jobs ? "$jobs jobs failed." : null, $failed ? "$failed messages could not be sent since yesterday." : null]))]);
    }

    // ------------------------------------------------------------------ customers

    public function customers(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => 'nullable|string|max:100', 'state' => 'nullable|in:trial,active,grace,read_only,suspended', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|between:1,100']);
        $all = Institute::whereNotNull('hub_user_id')->when($data['search'] ?? null, function ($q, string $text): void {
            $like = self::like($text);
            $q->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('access', 'like', $like)->when(ctype_digit($text), fn ($q) => $q->orWhere('hub_user_id', $text)));
        })->orderByDesc('id')->get()->when($data['state'] ?? null, fn ($c, $state) => $c->filter(fn (Institute $b): bool => self::state($b) === $state));

        return response()->json(['total' => $all->count(), 'items' => $all->forPage($data['page'] ?? 1, $data['per_page'] ?? 25)->map(self::one(...))->values()]);
    }

    /** @return array<string, mixed> */
    private static function one(Institute $b): array
    {
        return Tenant::for($b, function () use ($b): array {
            $used = fn (int $n, ?int $most): array => ['used' => $n, 'limit' => $most, 'warn' => $most !== null && $n >= $most * 0.8, 'full' => $most !== null && $n >= $most];
            $room = $b->allows('storage_gb');
            $ends = $b->access['ends_at'] ?? null;

            return ['id' => $b->id, 'name' => $b->name, 'owner' => ['name' => DB::table('members')->where('institute_id', $b->id)->where('role', 'owner')->value('name'), 'geckox_id' => $b->hub_user_id], 'state' => self::state($b), 'suspended_reason' => $b->suspended_reason, 'delete_requested_at' => $b->delete_requested_at?->toIso8601String(),
                'plan_name' => $b->access['plan_name'] ?? null, 'license' => $b->access['license'] ?? null, 'ends_at' => $ends ? date('c', $ends) : null, 'last_active_at' => $b->active_at?->toIso8601String(), 'support_until' => null,
                'usage' => ['branches' => $used(DB::table('branches')->where('institute_id', $b->id)->where('is_active', true)->count(), self::most($b, 'max_branches')), 'students' => $used(DB::table('students')->where('institute_id', $b->id)->where('state', 'active')->count(), self::most($b, 'max_students')), 'users' => $used(Member::whereIn('role', Member::STAFF)->where('is_active', true)->count(), self::most($b, 'max_users')),
                    'devices' => $used(self::logins()->count(), self::most($b, 'max_devices')),
                    'storage_mb' => $used((int) round(DB::table('files')->where('institute_id', $b->id)->sum('bytes') / 1048576), $room === null ? null : (int) ($room * 1024))]];
        });
    }

    private static function logins(): Builder
    {
        return Login::with('member')->where('expires_at', '>', now())->whereHas('member', fn ($q) => $q->whereIn('role', Member::STAFF));
    }

    private static function most(Institute $b, string $key): ?int
    {
        $most = $b->allows($key);

        return $most === null ? null : (int) $most;
    }

    private static function find(Request $request): Institute
    {
        return Institute::findOrFail($request->validate(['company' => 'required|integer'])['company']);
    }

    public function customer(Request $request): JsonResponse
    {
        $b = self::find($request);

        return response()->json(self::one($b) + ['checked_at' => $b->access_checked_at?->toIso8601String(), 'created_at' => $b->created_at->toIso8601String(), 'devices' => Tenant::for($b, fn () => self::logins()->orderByDesc('seen_at')->get()
            ->map(fn (Login $d): array => ['id' => $d->id, 'name' => mb_substr((string) $d->agent, 0, 60), 'platform' => $d->app ? 'Android app' : 'browser', 'app_version' => '', 'user' => ['name' => $d->member->name], 'last_seen_at' => $d->seen_at?->toIso8601String()])->all())]);
    }

    public function recheck(Request $request, Hub $hub): JsonResponse
    {
        $b = self::find($request);
        $b->update(['access_checked_at' => null]);
        $hub->refresh($b);

        return response()->json(self::one($b->fresh()));
    }

    /** Everything stays readable for them; only new entries stop. */
    public function suspend(Request $request): JsonResponse
    {
        $b = self::find($request);
        $data = $request->validate(['suspend' => 'required|boolean', 'reason' => 'nullable|string|max:300']);
        $b->update(['suspended_reason' => $data['suspend'] ? ($data['reason'] ?? 'Suspended') : null]);

        return response()->json(self::one($b));
    }

    // ------------------------------------------------------------------ settings

    public function settings(): JsonResponse
    {
        return response()->json(['providers' => (object) [], 'settings' => Platform::rules()]);
    }

    /** What is sent empty goes back to what the product started with. */
    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate(['settings' => 'required|array', 'settings.support_whatsapp' => 'nullable|string|max:20', 'settings.kind_kg' => 'nullable|boolean', 'settings.kind_school' => 'nullable|boolean', 'settings.kind_madrasa' => 'nullable|boolean', 'settings.kind_coaching' => 'nullable|boolean',
            'settings.readmission_words' => 'nullable|string|max:500', 'settings.readmission_text' => 'nullable|string|max:1000', 'settings.teacher_text' => 'nullable|string|max:1000', 'settings.extra_most' => 'nullable|integer|between:1,500', 'settings.extra_classes' => 'nullable|integer|between:1,60', 'settings.extra_metro' => 'nullable|integer|between:0,100000', 'settings.extra_district' => 'nullable|integer|between:0,100000', 'settings.extra_other' => 'nullable|integer|between:0,100000', 'settings.extra_teacher' => 'nullable|integer|between:0,100',
            'settings.referral_percent' => 'nullable|integer|between:0,50', 'settings.warn_days' => 'nullable|integer|between:1,60', 'settings.help_video' => 'nullable|url:https|max:300'])['settings'];
        $phone = $data['support_whatsapp'] ?? null;
        filled($phone) && Phone::clean($phone) === null && throw ValidationException::withMessages(['settings.support_whatsapp' => 'Enter a mobile number of Bangladesh with 11 digits.']);
        array_key_exists('support_whatsapp', $data) && $data['support_whatsapp'] = Phone::clean($phone);
        // Kept only where it differs, so a better default of a later version reaches everybody who never changed it.
        $new = array_replace(Platform::get('settings') ?? [], array_intersect_key($data, Defaults::RULES));
        Platform::put('settings', array_filter($new, fn ($v, string $k): bool => $v !== null && $v !== '' && $v != Defaults::RULES[$k], ARRAY_FILTER_USE_BOTH));

        return $this->settings();
    }
}
