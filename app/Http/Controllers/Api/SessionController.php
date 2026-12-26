<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Refused;
use App\Http\Controllers\Controller;
use App\Models\Institute;
use App\Models\Login;
use App\Models\Member;
use App\Models\PushEnd;
use App\Models\Student;
use App\Services\Acts\Office;
use App\Services\Doors;
use App\Services\Grader;
use App\Services\Hub;
use App\Services\Reports;
use App\Services\Setup;
use App\Services\Starter;
use App\Services\WebPush;
use App\Support\Counter;
use App\Support\Defaults;
use App\Support\Kinds;
use App\Support\Look;
use App\Support\Modules;
use App\Support\Phone;
use App\Support\Platform;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/** The door: who is in, with a PIN or from the website, and what the app needs to start. */
class SessionController extends Controller
{
    public function __construct(private readonly Doors $doors, private readonly Hub $hub) {}

    /** Whoever comes: the face of the product, and who they are when they are signed in. */
    public function door(Request $request): JsonResponse
    {
        $login = $this->doors->find($request);
        $login && $this->hub->refresh(Tenant::institute());

        return response()->json(['brand' => Platform::brand(), 'fonts' => ['list' => Look::names(false), 'text' => array_keys(Look::fonts(true))], 'support' => array_intersect_key(Platform::rules(), ['support_whatsapp' => 1, 'help_video' => 1]), 'push_key' => WebPush::keys()['public'], 'me' => $login ? self::me($login) : null])->header('Cache-Control', 'no-store');
    }

    /** @return array<string, mixed> */
    public static function me(Login $login): array
    {
        [$i, $m] = [Tenant::institute(), Tenant::member()];
        $staff = $m->isStaff();
        $settings = array_replace(Defaults::settings($i), $i->settings);
        // What only the office needs is not sent to homes.
        $staff || $settings = array_intersect_key($settings, array_flip(['words', 'language', 'hijri_shift', 'weekend', 'look', 'talk_from', 'talk_to', 'hifz_words', 'mushaf', 'show_place', 'mark_design', 'waqts', 'meals', 'signatures', 'receipt_note', 'fee_heads', 'student_login']));
        $m->can('settings') || $settings = array_diff_key($settings, ['devices' => 1, 'complaint_to' => 1, 'coupons' => 1]);
        $look = (array) $i->setting('look');
        $kept = Platform::get('brand') ?? [];
        // Kindergartens and coaching centres start with rounder titles, unless the admin or the institute chose others.
        $heading = $look['heading'] ?? $kept['font_en'] ?? (in_array($i->families()[0], ['kg', 'coaching'], true) ? 'baloo' : null);

        return [
            'member' => ['uuid' => $m->uuid, 'name' => $m->name, 'role' => $m->role, 'phone' => $m->phone, 'title' => $m->data['title'] ?? null, 'prefs' => $m->prefs ?? (object) [], 'by_pin' => $login->by_pin, 'new_pin' => $m->pin_first && $login->by_pin, 'branch' => $m->branch?->uuid],
            'rights' => array_values(array_filter(array_keys(Member::RIGHTS), fn (string $r): bool => $m->can($r))),
            'keeper' => $staff && Modules::has('safety') && in_array($m->uuid, Office::keepers(), true),
            'institute' => ['uuid' => $i->uuid, 'code' => $i->code, 'slug' => $i->slug, 'domain' => $i->domain, 'name' => $i->name, 'name_en' => $i->name_en, 'name_ar' => $i->name_ar, 'kinds' => $i->kinds, 'families' => $i->families(), 'phone' => $i->phone, 'address' => $i->address, 'logo' => $i->logoUrl(), 'settings' => $settings, 'words' => array_replace(Starter::words($i->kinds), array_filter((array) $i->setting('words'))), 'gateway' => $i->secrets['gateway'] ?? null, 'site_url' => $i->domain ? 'https://'.$i->domain : url('s/'.$i->slug)],
            'letters' => Look::letters($look['body'] ?? $kept['font'] ?? null, $heading), 'size' => $m->prefs['size'] ?? $look['size'] ?? 'm',
            'modules' => Modules::on($i), 'possible' => $staff ? array_map(fn (string $x): array => ['id' => $x, 'name' => Modules::ALL[$x][0]], Modules::possible($i)) : [],
            'registers' => Kinds::forApp($m), 'running' => $i->isRunning(), 'suspended' => $i->suspended_reason !== null,
            'access' => $staff ? ['status' => $i->access['status'] ?? null, 'trial' => $i->access['trial'] ?? false, 'plan' => $i->access['plan_name'] ?? null, 'ends_at' => isset($i->access['ends_at']) ? Carbon::createFromTimestamp($i->access['ends_at'], config('app.timezone'))->toIso8601String() : null, 'grace_until' => $i->access['grace_until'] ?? null, 'entitlements' => $i->access['entitlements'] ?? null] : null,
            'warn_days' => (int) Platform::rule('warn_days'), 'plans_url' => app(Hub::class)->page('plans', $i->license ? ['license' => $i->license] : ['new_license' => '1']),
            'prefix' => $login->prefix, 'receipts' => $login->prefix ? Counter::now("receipt:$login->prefix") : 0, 'app' => $login->app,
            'templates' => $m->can('exams') || $m->can('settings') ? Grader::TEMPLATES : null, 'texts' => $staff ? array_replace(Defaults::TEXTS, array_filter((array) $i->setting('texts'))) : null, 'accounts' => Defaults::ACCOUNTS,
            'reports' => $staff ? array_map(fn (array $r): array => ['title' => $r[0], 'asks' => $r[3], 'module' => $r[2]], array_filter(Reports::ALL, fn (array $r): bool => collect(explode(',', $r[1]))->contains(fn (string $x): bool => $m->can($x)) && ($r[2] === null || Modules::has($r[2])))) : null,
            'rights_all' => $m->can('staff') ? Member::RIGHTS : null, 'papers' => $m->can('students') ? Office::PAPERS : null,
            'rules' => $staff ? array_intersect_key(Platform::rules(), array_flip(['teacher_text', 'extra_most', 'extra_classes', 'extra_metro', 'extra_district', 'extra_other', 'extra_teacher', 'readmission_text'])) : null, 'open_kinds' => Platform::openKinds(), 'kind_names' => Modules::KIND_NAMES,
        ];
    }

    /** @param array{0: Login, 1: string} $opened */
    private function in(array $opened, Request $request): JsonResponse
    {
        [$login, $key] = $opened;
        Tenant::use(Tenant::institute(), Member::with('branch')->find($login->member_id));
        $answer = response()->json(['me' => self::me($login)] + ($login->app ? ['key' => $key] : []));
        $path = parse_url((string) config('app.url'), PHP_URL_PATH) ?: '/';

        return $login->app ? $answer : $answer->withCookie(cookie(Doors::KEY, $key, 60 * 24 * 60, $path, null, null, true, false, 'lax'));
    }

    /** With the code of the institute, a number and a PIN. */
    public function pin(Request $request): JsonResponse
    {
        $d = $request->validate(['code' => 'required|string|max:8', 'who' => 'required|string|max:30', 'pin' => 'required|string|max:12', 'member' => 'nullable|uuid']);
        $found = $this->doors->pin($d['code'], $d['who'], $d['pin']);
        $found = isset($d['member']) ? $found->where('uuid', $d['member'])->values() : $found;
        if ($found->count() > 1) {
            return response()->json(['choose' => $found->map(fn (Member $m): array => ['uuid' => $m->uuid, 'name' => $m->name, 'role' => $m->role])]);
        }
        $m = $found->first() ?? throw new Refused('PIN', 'কোড, নম্বর বা পিন ঠিক নেই।', 'The code, number or PIN is not right.');
        if ($m->role === 'student' && ! isset(Student::find($m->student_id)?->consents['login'])) {
            throw new Refused('CONSENT', 'নিজে ঢুকতে অভিভাবকের অনুমতি লাগবে।', 'The guardian has to allow this first.', 403);
        }

        return $this->in($this->doors->open($m, $request, true), $request);
    }

    /** The first PIN came on paper; this is their own. */
    public function newPin(Request $request): JsonResponse
    {
        $d = $request->validate(['pin' => 'required|string|regex:/^\d{4,8}$/', 'old' => 'nullable|string|max:12']);
        $m = Tenant::member();
        if (! $m->pin_first && ! Hash::check((string) ($d['old'] ?? ''), (string) $m->pin)) {
            Doors::missed($m);
            throw new Refused('PIN', 'এখনকার পিনটি ঠিক নেই।', 'The present PIN is not right.');
        }
        if (Hash::check($d['pin'], (string) $m->pin) || count(array_unique(str_split($d['pin']))) < 2 || in_array($d['pin'], ['1234', '12345', '123456', '4321'], true)) {
            throw new Refused('EASY', 'এই পিন সহজে অনুমান করা যায় বা আগেরটির মতো। অন্য একটি দিন।', 'Choose a PIN that is harder to guess and different from the old one.');
        }
        $m->forceFill(['pin' => Hash::make($d['pin']), 'pin_first' => false])->save();

        return response()->json(['me' => self::me($request->attributes->get('login'))]);
    }

    /** The phone app comes back from the browser with a code that works once. */
    public function enter(Request $request): JsonResponse
    {
        $d = $request->validate(['code' => 'required|string|max:100', 'secret' => 'required|string|max:200']);

        return $this->in($this->doors->open($this->doors->redeem($d['code'], $d['secret']), $request), $request);
    }

    public function leave(Request $request): JsonResponse
    {
        $login = $request->attributes->get('login');
        PushEnd::where('member_id', $login->member_id)->where('hash', (string) $request->input('end'))->delete();
        $login->delete();

        return response()->json(['ok' => true])->withCookie(cookie()->forget(Doors::KEY, parse_url((string) config('app.url'), PHP_URL_PATH) ?: '/'));
    }

    // ------------------------------------------------------------------ several institutes of one owner

    private static function owner(): int
    {
        $m = Tenant::member();

        return $m->role === 'owner' && $m->hub_user_id ? (int) $m->hub_user_id : throw new Refused('NOT_ALLOWED', 'শুধু মালিক প্রতিষ্ঠান বদলাতে পারেন।', 'Only the owner can do this.', 403);
    }

    public function institutes(): JsonResponse
    {
        return response()->json(['institutes' => Institute::where('hub_user_id', self::owner())->orderBy('id')->get()->map(fn (Institute $i): array => ['uuid' => $i->uuid, 'name' => $i->name, 'kinds' => $i->kinds, 'logo' => $i->logoUrl(), 'running' => $i->isRunning(), 'plan' => $i->access['plan_name'] ?? null, 'here' => $i->id === Tenant::id()]), 'kinds' => Platform::openKinds()]);
    }

    public function switch(Request $request): JsonResponse
    {
        $i = Institute::where('hub_user_id', self::owner())->where('uuid', (string) $request->input('institute'))->firstOrFail();
        $user = (int) Tenant::member()->hub_user_id;
        $request->attributes->get('login')->delete();
        Tenant::use($i);
        $this->hub->refresh($i);

        return $this->in($this->doors->open(Member::where('role', 'owner')->where('hub_user_id', $user)->firstOrFail(), $request), $request);
    }

    /** One more institute. It has nothing in common with the first one but the owner. */
    public function another(Request $request, Setup $setup): JsonResponse
    {
        $d = $request->validate(['name' => 'required|string|max:120', 'phone' => 'required|string|max:20', 'kinds' => 'required|array|min:1|max:7', 'kinds.*' => 'in:'.implode(',', Platform::openKinds())]);
        $user = self::owner();
        Institute::where('hub_user_id', $user)->count() < 20 || throw new Refused('MANY', 'আরও প্রতিষ্ঠান যোগ করতে GeckoX সাপোর্টে জানান।', 'Please ask support to add more.');
        $phone = Phone::clean($d['phone']) ?? throw new Refused('PHONE', 'মোবাইল নম্বর ১১ সংখ্যার হতে হবে।', 'The mobile number needs 11 digits.');
        $i = $setup->open($d['name'], ['id' => $user, 'name' => Tenant::member()->name, 'phone' => $phone], array_values(array_unique($d['kinds'])));
        $this->hub->refresh($i);

        return response()->json(['institute' => $i->uuid, 'running' => $i->fresh()->isRunning()]);
    }

    // ------------------------------------------------------------------ notifications

    public function listen(Request $request): JsonResponse
    {
        $d = $request->validate(['endpoint' => 'required|string|max:1000', 'keys.p256dh' => 'required|string|max:120', 'keys.auth' => 'required|string|max:60']);
        WebPush::good($d['endpoint']) || throw new Refused('BROWSER', 'এই ব্রাউজারে নোটিফিকেশন চালু করা গেল না।', 'Notifications do not work in this browser.');
        PushEnd::withoutGlobalScopes()->where('hash', $hash = hash('sha256', $d['endpoint']))->delete();
        PushEnd::create(['member_id' => Tenant::member()->id, 'hash' => $hash, 'endpoint' => $d['endpoint'], 'key' => $d['keys']['p256dh'], 'auth' => $d['keys']['auth']]);

        return response()->json(['hash' => $hash]);
    }

    /** A person can end the sign-in of their other phones. */
    public function others(Request $request): JsonResponse
    {
        Login::where('member_id', Tenant::member()->id)->where('id', '!=', $request->attributes->get('login')->id)->delete();

        return response()->json(['ok' => true]);
    }
}
