<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Refused;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Enrolment;
use App\Models\File;
use App\Models\Institute;
use App\Models\Lesson;
use App\Models\Member;
use App\Models\Message;
use App\Models\Record;
use App\Models\Student;
use App\Models\Talk;
use App\Services\Acts\Daily;
use App\Services\Starter;
use App\Support\Audits;
use App\Support\Picture;
use App\Support\Platform;
use App\Support\Reach;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Files, and what only the head or the owner sets up. */
class OfficeController extends Controller
{
    // ------------------------------------------------------------------ files, all locked with the key of the server

    private const TYPES = ['application/pdf' => 'pdf', 'audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mp4' => 'm4a', 'audio/mpeg' => 'mp3', 'audio/aac' => 'aac', 'video/webm' => 'webm'];

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['uuid' => 'required|uuid', 'subject' => 'required|string|max:16', 'subject_uuid' => 'required|uuid', 'student' => 'nullable|uuid', 'file' => 'required|file|max:10240']);
        if ($old = File::where('uuid', $d['uuid'])->first()) {
            return response()->json(['uuid' => $old->uuid]);
        }
        $s = isset($d['student']) ? Reach::student(Student::need($d['student'])) : null;
        Tenant::member()->isStaff() || $s !== null || in_array($d['subject'], ['talk'], true) || Reach::no();
        $room = Tenant::institute()->allows('storage_gb');
        $room === null || File::sum('bytes') < $room * 1073741824 || throw new Refused('STORAGE', 'ফাইল রাখার জায়গা শেষ। প্যাকেজ বাড়ান।', 'There is no more room for files.', 402);
        $up = $request->file('file');
        $type = (string) $up->getMimeType();
        $path = 'files/'.Tenant::id().'/'.$d['uuid'];
        if (str_starts_with($type, 'image/')) {
            [$bytes, $type] = [Picture::lock((string) $up->get(), $path, $d['subject'] === 'omr' ? 1400 : 1600), 'image/jpeg'];
        } else {
            isset(self::TYPES[$type]) || throw new Refused('TYPE', 'ছবি, PDF বা ভয়েস নোট দিন। ভিডিওর জন্য YouTube-এর লিংক দিন।', 'Use a picture, a PDF or a voice note. For a video give a link.');
            Storage::disk('local')->put($path, $locked = Crypt::encryptString((string) $up->get()));
            $bytes = strlen($locked);
            $type = $type === 'video/webm' ? 'audio/webm' : $type;
        }
        File::create(['uuid' => $d['uuid'], 'subject' => $d['subject'], 'subject_uuid' => $d['subject_uuid'], 'student_id' => $s?->id, 'type' => $type, 'bytes' => $bytes, 'member_id' => Tenant::member()->id]);

        return response()->json(['uuid' => $d['uuid']]);
    }

    public function show(string $uuid): Response
    {
        $f = File::where('uuid', $uuid)->firstOrFail();
        self::may($f) || Reach::no();

        return self::send($f);
    }

    public static function send(File $f, bool $public = false): Response
    {
        return response(Picture::unlock("files/$f->institute_id/$f->uuid"), 200, ['Content-Type' => $f->type, 'Cache-Control' => ($public ? 'public' : 'private').', max-age=604800', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    /** A picture of a child is for its own guardian and for staff who reach the child. A file of a class is for that class. */
    private static function may(File $f): bool
    {
        $m = Tenant::member();
        if ($f->member_id === $m->id) {
            return true;
        }
        if ($f->student_id !== null) {
            if (! $m->isStaff()) {
                return Reach::children($m)->contains('id', $f->student_id);
            }
            if (in_array($f->subject, ['blocked'], true)) {
                return $m->can('blocked');
            }
            Reach::student(Student::findOrFail($f->student_id));

            return true;
        }
        if ($m->isStaff()) {
            return $f->subject !== 'blocked' || $m->can('blocked');
        }
        $groups = Reach::groups($m);
        $r = Record::byUuid($f->subject_uuid);
        if ($r !== null) {
            return match (true) {
                $r->kind === 'notice' => true, $r->student_id !== null => Reach::children($m)->contains('id', $r->student_id), $r->group_id !== null => in_array($r->group_id, $groups, true), default => $r->kind === 'question',
            };
        }
        $l = Lesson::byUuid($f->subject_uuid);
        $t = $l ? null : Talk::byUuid($f->subject_uuid);

        return ($l && in_array($l->group_id, $groups, true)) || ($t && (in_array($t->group_id, $groups, true) || Reach::children($m)->contains('id', $t->student_id)));
    }

    // ------------------------------------------------------------------ the institute

    private static function owner(): Member
    {
        $m = Tenant::member();

        return $m->role === 'owner' ? $m : Reach::no();
    }

    public function logo(Request $request): JsonResponse
    {
        Tenant::member()->can('settings') || Reach::no();
        $request->validate(['file' => 'nullable|file|max:5120']);
        $i = Tenant::institute();
        $i->update(['logo' => $request->hasFile('file') ? Picture::keep((string) $request->file('file')->get(), "institutes/$i->uuid", 512) : null]);

        return response()->json(['logo' => $i->logoUrl()]);
    }

    public function slug(Request $request): JsonResponse
    {
        Tenant::member()->can('site') || Reach::no();
        $slug = Str::slug($request->validate(['slug' => 'required|string|between:4,40'])['slug']);
        strlen($slug) >= 4 && ! Institute::where('slug', $slug)->where('id', '!=', Tenant::id())->exists() || throw new Refused('SLUG', 'এই ঠিকানা নেওয়া হয়ে গেছে বা ঠিক নয়। শুধু ইংরেজি অক্ষর ও সংখ্যা দিন।', 'This address is taken or not possible.');
        Tenant::institute()->update(['slug' => $slug]);

        return response()->json(['slug' => $slug]);
    }

    /** An own domain: first the owner proves it is theirs with a line in its DNS, then it can be used. */
    public function domain(Request $request): JsonResponse
    {
        self::owner();
        $d = $request->validate(['domain' => 'nullable|string|max:120', 'check' => 'nullable|boolean']);
        $i = Tenant::institute();
        $site = (array) $i->setting('site');
        if (blank($d['domain'] ?? null)) {
            $i->update(['domain' => null, 'settings' => ['site' => array_diff_key($site, ['domain' => 1])] + $i->settings]);

            return response()->json(['domain' => null]);
        }
        $name = strtolower(trim(preg_replace('#^https?://|/.*$#', '', $d['domain'])));
        preg_match('/^(?=.{4,120}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $name) && ! str_ends_with($name, (string) parse_url((string) config('app.url'), PHP_URL_HOST)) || throw new Refused('DOMAIN', 'ডোমেইনের নাম ঠিক নেই।', 'This is not a domain.');
        Institute::where('domain', $name)->where('id', '!=', $i->id)->exists() && throw new Refused('DOMAIN', 'এই ডোমেইন আরেক প্রতিষ্ঠানে যুক্ত আছে।', 'This domain is used already.');
        $sign = 'academy-'.substr(hash_hmac('sha256', "$i->uuid:$name", (string) config('app.key')), 0, 32);
        $i->update(['settings' => ['site' => ['domain' => $name] + $site] + $i->settings]);
        if ($d['check'] ?? false) {
            collect(@dns_get_record("_academy.$name", DNS_TXT) ?: [])->contains(fn (array $r): bool => trim($r['txt'] ?? '') === $sign) || throw new Refused('DNS', 'TXT রেকর্ডটি এখনো পাওয়া যায়নি। যোগ করার পর কিছুক্ষণ সময় লাগতে পারে।', 'The TXT record was not found yet.');
            $i->update(['domain' => $name]);
            Audits::note('site.domain', null, ['domain' => $name]);
        }

        return response()->json(['domain' => $i->domain, 'wanted' => $name, 'host' => "_academy.$name", 'sign' => $sign]);
    }

    /** Ready classes and subjects of a kind that is added later. */
    public function starter(Request $request): JsonResponse
    {
        self::owner();
        $kind = $request->validate(['kind' => 'required|in:'.implode(',', Platform::openKinds())])['kind'];
        in_array($kind, Tenant::institute()->kinds, true) || throw new Refused('KIND', 'আগে এই ধরনটি যোগ করুন।', 'Add this kind first.');
        Starter::fill(Tenant::institute(), [$kind]);

        return response()->json(['ok' => true]);
    }

    /** Asks for everything to be deleted. Nothing goes at once: thirty days to think, and only the owner. */
    public function delete(Request $request): JsonResponse
    {
        self::owner();
        $on = $request->boolean('ask');
        Tenant::institute()->update(['delete_requested_at' => $on ? now() : null]);
        Audits::note('institute.delete', null, ['asked' => $on]);

        return response()->json(['at' => Tenant::institute()->delete_requested_at?->toIso8601String()]);
    }

    /** What is used of the package. Automatic channels appear only when a super admin switched them on. */
    public function usage(): JsonResponse
    {
        Tenant::member()->can('settings') || Reach::no();
        $i = Tenant::institute();
        $month = now()->format('Y-m');

        return response()->json(['students' => [Student::where('state', 'active')->count(), $i->allows('max_students')], 'users' => [Member::whereIn('role', Member::STAFF)->where('is_active', true)->count(), $i->allows('max_users')], 'branches' => [Branch::where('is_active', true)->count(), $i->allows('max_branches')],
            'files' => [(int) File::sum('bytes'), $i->allows('storage_gb') === null ? null : (int) ($i->allows('storage_gb') * 1073741824)], 'backup_at' => $i->backup_at?->toIso8601String(), 'delete_at' => $i->delete_requested_at?->toIso8601String(),
            'channels' => collect(Platform::allowed($i))->except('share')->map(fn (array $c, string $name): array => ['name' => $name, 'used' => Message::where('channel', $name)->where('month', $month)->whereNotIn('state', ['failed', 'test'])->count(), 'quota' => $c['quota']])->values(), 'referral' => ['code' => $i->code, 'percent' => (int) Platform::rule('referral_percent'), 'by' => $i->setting('referred_by')]]);
    }

    /** Another institute told this one about the product. */
    public function referral(Request $request): JsonResponse
    {
        self::owner();
        $i = Tenant::institute();
        $i->setting('referred_by') === null || throw new Refused('THERE', 'রেফারেল আগেই লেখা হয়েছে।', 'There is a referral already.');
        $by = Institute::where('code', strtoupper(trim((string) $request->input('code'))))->where('id', '!=', $i->id)->where('hub_user_id', '!=', $i->hub_user_id)->first() ?? throw new Refused('CODE', 'কোডটি পাওয়া যায়নি।', 'There is no such code.');
        $i->update(['settings' => ['referred_by' => $by->code] + $i->settings]);
        Audits::note('referral', null, ['by' => $by->code]);

        return response()->json(['ok' => true]);
    }

    /** The file a ZKTeco machine gives on a stick: number, day and time in each line. */
    public function punches(Request $request, Daily $daily): JsonResponse
    {
        Tenant::member()->can('attend') && Tenant::member()->can('students') || Reach::no();
        $request->validate(['file' => 'required|file|max:5120']);

        return response()->json(Tenant::change(fn (): array => self::lines((string) $request->file('file')->get(), $daily)));
    }

    /** @return array{read: int, unknown: list<string>} */
    public static function lines(string $text, Daily $daily): array
    {
        [$read, $unknown] = [0, []];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (! preg_match('/^\s*(\S+)\s+(\d{4}-\d\d-\d\d)[ T](\d\d:\d\d)(?::\d\d)?/', $line, $m)) {
                continue;
            }
            $at = CarbonImmutable::parse("$m[2] $m[3]", config('app.timezone'));
            if ($at->isFuture() || $at->lt(now()->subDays(60))) {
                continue;
            }
            if ($s = Student::where('code', $m[1])->first()) {
                foreach (Enrolment::with('group')->where('student_id', $s->id)->where('state', 'active')->get() as $e) {
                    $daily->markOne($e, Daily::late($e->group, $at) ? 'L' : 'P', $at);
                }
                $read++;
            } elseif ($p = Member::whereIn('role', Member::STAFF)->where('staff_no', $m[1])->first()) {
                Daily::came($p, $at);
                Daily::came($p, $at, 'out');
                $read++;
            } else {
                $unknown[$m[1]] = $m[1];
            }
        }

        return ['read' => $read, 'unknown' => array_values($unknown)];
    }
}
