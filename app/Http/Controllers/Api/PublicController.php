<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Refused;
use App\Http\Controllers\Controller;
use App\Models\Charge;
use App\Models\Complaint;
use App\Models\ComplaintStep;
use App\Models\Document;
use App\Models\Enrolment;
use App\Models\File;
use App\Models\Group;
use App\Models\Institute;
use App\Models\Order;
use App\Models\Pay;
use App\Models\Receipt;
use App\Models\Record;
use App\Models\Result;
use App\Models\Student;
use App\Services\Acts\Office;
use App\Services\Gateway;
use App\Services\Notify;
use App\Services\PublicSite;
use App\Services\Reports;
use App\Support\Fields;
use App\Support\Look;
use App\Support\Platform;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** For everybody: the website of an institute, a result by roll and PIN, and papers that are checked by their QR code. */
class PublicController extends Controller
{
    /** @return array<string, mixed> */
    private static function face(Institute $i): array
    {
        return ['uuid' => $i->uuid, 'slug' => $i->slug, 'name' => $i->name, 'name_en' => $i->name_en, 'name_ar' => $i->name_ar, 'phone' => $i->phone, 'address' => $i->address, 'logo' => $i->logoUrl(), 'families' => $i->families(), 'letters' => Look::letters($i->setting('look')['body'] ?? null, $i->setting('look')['heading'] ?? (in_array($i->families()[0], ['kg', 'coaching'], true) ? 'baloo' : null))];
    }

    private static function open(string $slug): Institute
    {
        $i = Institute::where('slug', $slug)->firstOrFail();
        Tenant::use($i);

        return $i;
    }

    public function site(string $slug): JsonResponse
    {
        $i = self::open($slug);
        $page = PublicSite::page($i) ?? throw new Refused('NO_SITE', 'এই প্রতিষ্ঠানের ওয়েবসাইট এখনো চালু হয়নি।', 'This website is not open yet.', 404);

        return response()->json(['institute' => self::face($i), 'site' => $page, 'brand' => Platform::brand()])->header('Cache-Control', 'public, max-age=120');
    }

    public function photo(string $slug, string $uuid): Response
    {
        self::open($slug);
        PublicSite::shows($uuid) || abort(404);

        return OfficeController::send(File::where('uuid', $uuid)->firstOrFail(), true);
    }

    public function result(string $slug, Request $request): JsonResponse
    {
        $i = self::open($slug);
        $d = $request->validate(['exam' => 'required|uuid', 'group' => 'required|uuid', 'roll' => 'required|integer|min:1', 'pin' => 'required|digits:6']);
        PublicSite::page($i)['result'] ?? false ?: abort(404);

        return response()->json(['result' => PublicSite::result($d['exam'], $d['group'], (int) $d['roll'], $d['pin']) ?? throw new Refused('NO_RESULT', 'রোল বা পিন মেলেনি, অথবা ফল এখনো প্রকাশ হয়নি।', 'The roll or PIN is not right, or there is no result yet.', 404), 'institute' => self::face($i)]);
    }

    /** Admission from the website: an application for a class, or a lead for a course. */
    public function apply(string $slug, Request $request): JsonResponse
    {
        $i = self::open($slug);
        $page = PublicSite::page($i);
        ($page['admission'] ?? false) && $i->isRunning() || throw new Refused('CLOSED', 'এখন অনলাইনে ভর্তির আবেদন নেওয়া হচ্ছে না।', 'Online admission is closed.');
        // Machines fill in the field nobody sees.
        if (filled($request->input('website'))) {
            return response()->json(['ok' => true, 'no' => Str::upper(Str::random(6))]);
        }
        $data = (array) $request->input('data');
        $kind = $request->input('batch') || $request->input('course') ? 'lead' : 'applicant';
        if ($kind === 'lead') {
            $g = Group::byUuid($request->input('batch'));
            $data = ['name' => $data['name'] ?? null, 'phone' => $data['phone'] ?? null, 'level' => $data['level'] ?? null, 'course' => $g?->course ?? $request->input('course'), 'source' => 'ওয়েবসাইট'];
        } else {
            $data = array_diff_key($data, array_flip(['score', 'luck', 'test_on', 'note'])) + ['source' => 'ওয়েবসাইট'];
        }
        $clean = Fields::clean($kind, $data);
        $g = isset($clean['group']) ? Group::need($clean['group']) : null;
        $no = 'A'.today()->format('ymd').'-'.random_int(1000, 9999);
        Tenant::change(function () use ($kind, $clean, $g, $no, $i, $request): void {
            Record::where('kind', $kind)->where('created_at', '>=', now()->subDay())->where('data->phone', $clean['phone'])->count() < 5 || throw new Refused('MANY', 'এই নম্বর থেকে আজ আর আবেদন নেওয়া যাচ্ছে না। অফিসে ফোন করুন।', 'Too many applications from this number today.', 429);
            $r = Record::create(['kind' => $kind, 'state' => 'new', 'day' => today()->format('Y-m-d'), 'group_id' => $g?->id, 'data' => $clean + ['no' => $no, 'batch' => $request->input('batch')]]);
            Notify::staff('ask', $i->hasFamily('coaching') && $kind === 'lead' ? 'নতুন ভর্তির খোঁজ' : 'নতুন ভর্তির আবেদন', $clean['name'], "/records/$kind", "apply:$r->uuid", $kind === 'lead' ? 'leads' : 'students');
        });

        return response()->json(['ok' => true, 'no' => $no]);
    }

    /** A complaint without a name. The answer is a code; with it the person can come back and read what was done. */
    public function complain(string $slug, Request $request, Office $office): JsonResponse
    {
        self::open($slug);

        return response()->json(Tenant::change(fn (): array => $office->complaint(['uuid' => (string) Str::uuid(), 'against' => null, 'named' => false] + $request->only('kind', 'body', 'about', 'contact'))));
    }

    public function complaint(string $slug, Request $request): JsonResponse
    {
        self::open($slug);
        $c = Complaint::where('track', strtoupper((string) $request->input('track')))->first() ?? throw new Refused('CODE', 'কোডটি পাওয়া যায়নি।', 'There is no such code.', 404);
        if (filled($request->input('body'))) {
            ComplaintStep::create(['complaint_id' => $c->id, 'body' => mb_substr((string) $request->input('body'), 0, 3000)]);
        }

        return response()->json(['at' => $c->created_at->toIso8601String(), 'steps' => ComplaintStep::where('complaint_id', $c->id)->orderBy('id')->get()->map(fn (ComplaintStep $s): array => ['mine' => $s->member_id === null, 'state' => $s->state, 'body' => $s->body, 'at' => $s->created_at->toIso8601String()])]);
    }

    // ------------------------------------------------------------------ QR codes on paper

    /** A receipt, by a link nobody can guess. */
    public function receipt(string $token): JsonResponse
    {
        $r = Receipt::withoutGlobalScopes()->where('token', $token)->firstOrFail();
        $i = Institute::findOrFail($r->institute_id);
        Tenant::use($i);
        $pays = Pay::where('receipt_id', $r->id)->get();
        $labels = Charge::whereIn('id', $pays->pluck('charge_id')->filter())->pluck('label', 'id');
        $names = Student::whereIn('id', $pays->pluck('student_id'))->pluck('name', 'id');

        return response()->json(['institute' => self::face($i), 'receipt' => ['no' => $r->no, 'kind' => $r->kind, 'day' => $r->day->format('Y-m-d'), 'total' => $r->total, 'account' => Reports::accountName($r->account), 'name' => $r->student_id ? Student::find($r->student_id)?->name : (($r->data['hidden'] ?? false) ? 'নাম গোপন' : ($r->data['name'] ?? '')), 'fund' => isset($r->data['fund']) ? Reports::fundName($r->data['fund']) : null, 'goods' => $r->data['goods'] ?? null,
            'cancelled' => $r->cancels_id !== null || Receipt::where('cancels_id', $r->id)->exists(), 'note' => $i->setting('receipt_note'), 'lines' => $pays->groupBy(fn (Pay $p): string => $p->charge_id.'|'.$p->student_id)->map(fn ($p): array => ['label' => $labels[$p[0]->charge_id] ?? 'অগ্রিম', 'name' => $names[$p[0]->student_id] ?? '', 'amount' => (int) $p->sum('amount')])->filter(fn (array $l): bool => $l['amount'] !== 0)->values()]]);
    }

    /** Whether a certificate is real: what stands on it, and nothing more. */
    public function document(string $token): JsonResponse
    {
        $d = Document::withoutGlobalScopes()->where('token', $token)->firstOrFail();
        $i = Institute::findOrFail($d->institute_id);

        return response()->json(['institute' => self::face($i), 'document' => ['type' => Office::PAPERS[$d->type], 'no' => $d->no, 'day' => $d->day->format('Y-m-d'), 'name' => $d->data['name'], 'group' => $d->data['group'] ?? null, 'cancelled' => $d->cancelled !== null]]);
    }

    public function marksheet(string $uuid): JsonResponse
    {
        $r = Result::withoutGlobalScopes()->where('uuid', $uuid)->firstOrFail();
        $i = Institute::findOrFail($r->institute_id);
        Tenant::use($i);
        $r->load('exam', 'student');
        $r->exam->state === 'published' || abort(404);

        return response()->json(['institute' => self::face($i), 'marksheet' => ['exam' => $r->exam->name, 'name' => $r->student->name, 'roll' => $r->data['roll'], 'total' => $r->total, 'full' => $r->full, 'gpa' => $r->gpa, 'grade' => $r->grade]]);
    }

    /** An identity card shows the outside world only that it belongs to this institute. */
    public function card(string $uuid): JsonResponse
    {
        $s = Student::withoutGlobalScopes()->where('uuid', $uuid)->firstOrFail();
        $i = Institute::findOrFail($s->institute_id);
        Tenant::use($i);

        return response()->json(['institute' => self::face($i), 'card' => ['good' => $s->state === 'active' && Enrolment::where('student_id', $s->id)->whereIn('state', ['active', 'paused'])->exists()]]);
    }

    /** Back from the payment company, or a call of it. */
    public function paid(string $uuid, Request $request): RedirectResponse
    {
        $o = Order::withoutGlobalScopes()->where('uuid', $uuid)->firstOrFail();
        Tenant::use(Institute::findOrFail($o->institute_id));
        $good = Gateway::back($o, $request->all());

        return redirect()->away(url('fees').'?paid='.($good ? 'yes' : 'no'));
    }
}
