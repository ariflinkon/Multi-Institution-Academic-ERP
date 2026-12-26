<?php

namespace App\Http\Controllers;

use App\Models\Institute;
use App\Models\Login;
use App\Models\Member;
use App\Services\Doors;
use App\Services\Hub;
use App\Support\Platform;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as Answer;
use Throwable;

/** The page that loads the app, the way in from the website, and the pictures. */
class EntryController extends Controller
{
    public function __construct(private readonly Hub $hub, private readonly Doors $doors) {}

    public function app(Request $request): Response
    {
        // The website of an institute under its own domain: the same app, told by the name of the host which website to show.
        $host = strtolower($request->getHost());
        $site = $host === parse_url((string) config('app.url'), PHP_URL_HOST) ? null : Institute::where('domain', preg_replace('/^www\./', '', $host))->value('slug');
        $files = json_decode((string) @file_get_contents(public_path('build/manifest.json')), true)['src/main.tsx'] ?? null;
        abort_if($files === null, 503, 'The app has not been built. Run npm run build in ui/.');

        return response()->view('app', ['brand' => Platform::brand(), 'files' => $files, 'site' => $site])->header('Cache-Control', 'no-cache')->header('X-Frame-Options', 'SAMEORIGIN')->header('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    /** Off to the website, where the visitor signs in with Google, Facebook or e-mail. */
    public function login(Request $request): RedirectResponse
    {
        abort_unless($this->hub->ready(), 503, 'The connection with the account server is not set up.');
        $app = $request->filled('app');
        $here = $app ? null : $this->doors->find($request);
        if ($here && ! $here->by_pin && (! $request->filled('as') || (int) $request->query('as') === Tenant::member()->hub_user_id)) {
            return redirect('/');
        }
        $request->session()->put('state', $state = Str::random(40));
        $request->session()->put('challenge', $app ? $request->validate(['app' => ['required', 'regex:/^[A-Za-z0-9_-]{43}$/']])['app'] : null);

        return redirect()->away($this->hub->page('open', ['state' => $state]));
    }

    /** Back from the website with a code that works once. */
    public function sso(Request $request): RedirectResponse|Response
    {
        $state = $request->session()->pull('state');
        $challenge = $request->session()->pull('challenge');
        if (! is_string($state) || ! hash_equals($state, (string) $request->query('state'))) {
            return redirect('/login');
        }
        try {
            $answer = $this->hub->call('session', ['code' => (string) $request->query('code')]);
        } catch (Throwable $e) {
            Log::warning('Sign-in was not finished: '.$e->getMessage());

            return $challenge ? $this->back(['problem' => 'signin']) : redirect('/?problem=signin');
        }
        // The one that was used last; the others are one tap away under the name of the institute.
        $institute = Institute::where('hub_user_id', $answer['user']['id'])->orderByDesc('active_at')->first();
        if ($institute === null) {
            return redirect()->away($this->hub->page('start'));
        }
        Hub::assign((int) $answer['user']['id'], $answer);
        $institute->refresh();
        Tenant::use($institute);
        $member = Member::where('hub_user_id', $answer['user']['id'])->firstOrFail();

        return $challenge ? $this->back(['code' => $this->doors->code($member, $challenge)]) : $this->enter($member, $request);
    }

    /** From the browser of the phone to the app. A browser may refuse to open an app by itself, so there is a button too. @param array<string, string> $query */
    private function back(array $query): Response
    {
        return response()->view('back', ['brand' => Platform::brand(), 'to' => config('academy.app.id').'://in?'.http_build_query($query)])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer')->header('X-Frame-Options', 'DENY');
    }

    private function enter(Member $member, Request $request): RedirectResponse
    {
        Login::where('expires_at', '<', now())->delete();
        [, $key] = $this->doors->open($member, $request);
        $path = parse_url((string) config('app.url'), PHP_URL_PATH) ?: '/';

        return redirect('/')->withCookie(cookie(Doors::KEY, $key, 60 * 24 * 60, $path, null, null, true, false, 'lax'));
    }

    // ------------------------------------------------------------------ pictures

    /** The logo of the product. The name of the file changes with its content, so it can be kept for ever. */
    public function brand(string $file): Answer
    {
        return $this->picture("brand/$file");
    }

    /** The built-in sign of the product in any colour, for when there is no icon. */
    public function mark(string $colour): Answer
    {
        return response(str_replace('#2A3150', "#$colour", (string) file_get_contents(public_path('icon.svg'))), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    /** The logo of an institute. */
    public function media(string $institute, string $file): Answer
    {
        return $this->picture("institutes/$institute/$file");
    }

    private function picture(string $path): Answer
    {
        abort_unless(Storage::disk('local')->exists($path), 404);
        $type = str_ends_with($path, '.svg') ? 'image/svg+xml' : 'image/png';

        // An SVG opened by itself is a page. This keeps it a picture.
        return response((string) Storage::disk('local')->get($path), 200, ['Content-Type' => $type, 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox"]);
    }

    /** The worker keeps the app itself on the device and shows notifications. It must lie at the root of the app to have a say there. */
    public function worker(): Answer
    {
        $build = json_decode((string) @file_get_contents(public_path('build/manifest.json')), true) ?? [];
        $files = collect($build)->flatMap(fn (array $f): array => [$f['file'], ...($f['css'] ?? []), ...($f['assets'] ?? [])])->unique()->reject(fn (string $f): bool => (bool) preg_match('/katex/i', $f))->map(fn (string $f): string => url("build/$f"))->values();
        $text = str_replace(['"__FILES__"', '__VERSION__', '__ROOT__'], [json_encode($files, JSON_UNESCAPED_SLASHES), substr(hash('sha256', $files->implode('|').url('/')), 0, 12), rtrim(url('/'), '/').'/'], (string) file_get_contents(resource_path('worker.js')));

        return response($text, 200, ['Content-Type' => 'text/javascript', 'Cache-Control' => 'no-cache']);
    }

    /** So the app can be put on the home screen, with the name and icon that count now. */
    public function manifest(): Answer
    {
        $brand = Platform::brand();
        $icon = $brand['pictures']['icon'] ?? $brand['pictures']['mark'];
        $app = $brand['pictures']['app'];

        return response()->json(['name' => $brand['title'], 'short_name' => $brand['name'], 'start_url' => rtrim(url('/'), '/').'/', 'scope' => rtrim(url('/'), '/').'/', 'display' => 'standalone', 'background_color' => $brand['colours']['ground'], 'theme_color' => $brand['colours']['main'],
            'icons' => [...($app ? [['src' => $app, 'sizes' => '512x512', 'type' => 'image/png']] : []), ['src' => $icon, 'sizes' => 'any', 'type' => str_ends_with($icon, '.svg') ? 'image/svg+xml' : 'image/png']],
        ])->header('Content-Type', 'application/manifest+json')->header('Cache-Control', 'no-cache');
    }
}
