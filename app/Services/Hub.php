<?php

namespace App\Services;

use App\Models\Institute;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** The website: whose account it is and what they bought. Every call between the two servers is signed with a shared secret. */
class Hub
{
    public function ready(): bool
    {
        return filled(config('academy.hub.secret'));
    }

    public function url(string $path): string
    {
        return rtrim((string) config('academy.hub.url'), '/').'/'.ltrim($path, '/');
    }

    /** A page of the website about this product: start, open, plans. @param array<string, string> $query */
    public function page(string $name, array $query = []): string
    {
        return $this->url('tools/'.config('academy.code')."/$name").($query ? '?'.http_build_query($query) : '');
    }

    /** Signs out there too. */
    public function closeUrl(int $user): string
    {
        $time = (string) time();

        return $this->page('close', ['time' => $time, 'signature' => self::signature('tool-to-site', "close/$user", $time, '')]);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function call(string $name, array $data, int $seconds = 8): array
    {
        if (! $this->ready()) {
            throw new RuntimeException('ACADEMY_TOOL_SECRET is not set.');
        }
        $path = '/api/tools/'.config('academy.code')."/$name";
        $body = json_encode((object) $data, JSON_UNESCAPED_UNICODE);
        $time = (string) time();
        $answer = Http::timeout($seconds)->connectTimeout(3)->acceptJson()->withHeaders(['X-GX-Timestamp' => $time, 'X-GX-Signature' => self::signature('tool-to-site', $path, $time, $body)])
            ->withBody($body, 'application/json')->post($this->url($path))->throw()->json();

        return is_array($answer) ? $answer : throw new RuntimeException('The website gave an unreadable answer.');
    }

    public function verify(Request $request): bool
    {
        $time = (string) $request->header('X-GX-Timestamp');

        return $this->ready() && ctype_digit($time) && abs(time() - (int) $time) <= 60
            && hash_equals(self::signature('site-to-tool', '/'.$request->path(), $time, $request->getContent()), strtolower((string) $request->header('X-GX-Signature')));
    }

    public static function signature(string $direction, string $path, string $time, string $body): string
    {
        return hash_hmac('sha256', implode("\n", [$direction, $path, $time, hash('sha256', $body)]), (string) config('academy.hub.secret'));
    }

    /** Asks for the package again when what we know is old. A silent website changes nothing. */
    public function refresh(Institute $institute): void
    {
        if ($institute->hub_user_id === null || ! $this->ready() || $institute->access_checked_at?->gt(now()->subMinutes((int) config('academy.hub.fresh_minutes')))) {
            return;
        }
        try {
            self::assign((int) $institute->hub_user_id, $this->call('access', ['user' => $institute->hub_user_id], 4));
            $institute->refresh();
        } catch (Throwable $e) {
            Log::info('The website did not tell the package: '.$e->getMessage());
            // Not asked again on every click while it is silent. A package that ended in the meantime ends here too.
            $institute->update(['access' => self::aged($institute->access), 'access_checked_at' => now()->subMinutes((int) config('academy.hub.fresh_minutes') - 3)]);
        }
    }

    /**
     * An owner can have several institutes, and each needs a package of its own. An institute keeps the licence it has. A new licence goes to one
     * without any, then to one whose package has ended or was a trial; one of the same family (kg, school, madrasa, coaching) comes first.
     *
     * @param  array<string, mixed>  $answer
     */
    public static function assign(int $user, array $answer): void
    {
        $all = collect($answer['licenses'] ?? array_filter([$answer['access'] ?? null]))->keyBy('license');
        $institutes = Institute::where('hub_user_id', $user)->orderBy('id')->get();
        $given = $institutes->pluck('license')->filter()->intersect($all->keys());
        $runs = fn (?array $a): bool => in_array($a['status'] ?? null, ['active', 'grace'], true);
        $now = fn (Institute $i): ?array => $given->contains($i->license) ? $all[$i->license] : null;
        foreach ($all->except($given->all())->filter($runs)->sortBy('trial') as $license => $a) {
            $wants = $institutes->filter(fn (Institute $i): bool => ! $runs($now($i)) || ($now($i)['trial'] && ! $a['trial']))
                ->sortBy(fn (Institute $i): array => [(int) ! $i->hasFamily(explode('-', (string) $a['plan'])[0]), (int) ($now($i) !== null), $i->id])->first();
            if ($wants !== null) {
                $given = $given->reject(fn (string $l): bool => $l === $wants->license)->push($license);
                $wants->license = $license;
            }
        }
        foreach ($institutes as $i) {
            // One that never had a package shows the one that ended last, so the page can say when that was.
            $i->update(['license' => $now($i) ? $i->license : null, 'access' => $now($i) ?? ($institutes->count() === 1 ? $all->sortByDesc('ends_at')->first() : null), 'access_checked_at' => now()]);
        }
    }

    /** @param array<string, mixed>|null $access @return array<string, mixed>|null */
    private static function aged(?array $access): ?array
    {
        if ($access !== null && in_array($access['status'] ?? null, ['active', 'grace'], true) && ($access['ends_at'] ?? null) !== null && $access['ends_at'] < time()) {
            $access['status'] = ($access['grace_until'] ?? 0) > time() ? 'grace' : 'expired';
        }

        return $access;
    }
}
