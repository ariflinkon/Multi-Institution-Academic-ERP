<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Institute;
use App\Models\Login;
use App\Models\Member;
use App\Models\Student;
use App\Support\Counter;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Who is in. The owner comes from the sign-in of geckox.net. Staff, guardians and students open with the code of the institute, their number and a PIN.
 * The browser keeps the key in a cookie no script can read; the phone app sends it as a bearer token. Only hashes are stored.
 */
class Doors
{
    public const KEY = 'academy_key';

    private const PIN_TRIES = 5;

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return array{0: Login, 1: string} the login and its key, which is shown only now */
    public function open(Member $member, Request $request, bool $byPin = false): array
    {
        $app = $request->header('X-Academy-App') === '1';
        $most = Tenant::institute()->allows('max_devices');
        if ($member->isStaff() && $most !== null && $member->role !== 'owner') {
            $staff = Member::whereIn('role', Member::STAFF)->select('id');
            if (Login::whereIn('member_id', $staff)->where('expires_at', '>', now())->count() >= $most) {
                throw new Refused('DEVICES', 'আপনার প্যাকেজে আর ডিভাইস যোগ করা যায় না। সেটিংস থেকে পুরোনো একটি ডিভাইস বাদ দিতে বলুন।', 'Your package allows no more devices. Ask for an old one to be removed in Settings.', 402);
            }
        }
        $key = Str::random(48);
        // Every phone and browser that writes receipts has letters of its own, so two never write the same number.
        $login = Login::create(['member_id' => $member->id, 'by_pin' => $byPin, 'app' => $app, 'prefix' => $member->isStaff() ? self::prefix() : null, 'token' => self::hash($key), 'agent' => Str::limit((string) $request->userAgent(), 190, ''),
            'expires_at' => now()->addDays($byPin && ! $app ? 30 : 180), 'seen_at' => now()]);

        return [$login, $key];
    }

    /**
     * The owner signs in in the browser of the phone. What goes back to the app is a code that works once, for two minutes, and only together
     * with the secret whose hash (the challenge) the app sent along at the start. Another app that catches the address can do nothing with it.
     */
    public function code(Member $member, string $challenge): string
    {
        $code = Str::random(48);
        Cache::put('enter:'.self::hash($code), ['institute' => $member->institute_id, 'member' => $member->id, 'challenge' => $challenge], 120);

        return $code;
    }

    public function redeem(string $code, string $secret): Member
    {
        $kept = Cache::pull('enter:'.self::hash($code));
        if ($kept === null || ! hash_equals($kept['challenge'], rtrim(strtr(base64_encode(hash('sha256', $secret, true)), '+/', '-_'), '='))) {
            throw new Refused('SIGN_IN', 'ঢোকা সম্পূর্ণ হয়নি। আবার চেষ্টা করুন।', 'Signing in was not finished. Try again.');
        }
        Tenant::use(Institute::findOrFail($kept['institute']));

        return Member::where('is_active', true)->findOrFail($kept['member']);
    }

    public function find(Request $request): ?Login
    {
        $key = $request->bearerToken() ?: $request->cookie(self::KEY);
        $login = is_string($key) && $key !== '' ? Login::withoutGlobalScopes()->where('token', self::hash($key))->where('expires_at', '>', now())->first() : null;
        if ($login === null || ! ($institute = Institute::find($login->institute_id))) {
            return null;
        }
        Tenant::use($institute);
        $member = Member::with('branch')->find($login->member_id);
        if ($member === null || ! $member->is_active) {
            Tenant::use(null);

            return null;
        }
        Tenant::use($institute, $member);
        $login->seen_at?->gt(now()->subMinutes(5)) || $login->forceFill(['seen_at' => now()])->saveQuietly();

        return $login;
    }

    /**
     * Code of the institute, mobile number or student number, and PIN. One number can belong to several people (a teacher who is also a father),
     * so everybody whose PIN fits is an answer; the app asks when there is more than one.
     *
     * @return Collection<int, Member>
     */
    public function pin(string $code, string $who, string $pin): Collection
    {
        $wrong = fn () => new Refused('PIN', 'কোড, নম্বর বা পিন ঠিক নেই।', 'The code, number or PIN is not right.');
        $institute = Institute::where('code', strtoupper(trim($code)))->first() ?? throw $wrong();
        Tenant::use($institute);
        $phone = Phone::clean($who);
        $people = Member::with('branch')->where('is_active', true)->whereNotNull('pin')->where(function ($q) use ($phone, $who): void {
            $phone ? $q->where('phone', $phone) : $q->whereRaw('1 = 0');
            $q->orWhere('staff_no', $who)->orWhere(fn ($q) => $q->where('role', 'student')->whereIn('student_id', Student::where('code', strtoupper(trim($who)))->select('id')));
        })->get();
        $people->isEmpty() && throw $wrong();
        $free = $people->reject(fn (Member $m): bool => (bool) $m->pin_locked_until?->isFuture());
        if ($free->isEmpty()) {
            throw new Refused('PIN_LOCKED', 'অনেকবার ভুল পিন দেওয়া হয়েছে। ১৫ মিনিট পরে আবার চেষ্টা করুন।', 'Too many wrong PINs. Try again in 15 minutes.', 429);
        }
        $right = $free->filter(fn (Member $m): bool => Hash::check($pin, $m->pin))->values();
        if ($right->isEmpty()) {
            $free->each(self::missed(...));
            throw $wrong();
        }
        Member::whereKey($right->modelKeys())->toBase()->update(['pin_misses' => 0, 'pin_locked_until' => null]);

        return $right;
    }

    /** One wrong PIN. Counted in the database, so guesses at the same moment all count. */
    public static function missed(Member $member): void
    {
        Member::whereKey($member->id)->toBase()->increment('pin_misses');
        if ($member->fresh()->pin_misses >= self::PIN_TRIES) {
            Member::whereKey($member->id)->toBase()->update(['pin_misses' => 0, 'pin_locked_until' => now()->addMinutes(15)]);
        }
    }

    /** A, B, … Z, AA, AB, … without I and O, which look like digits. One that was used is never given again. */
    public static function prefix(): string
    {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $n = Counter::next('device') - 1;
        $text = '';
        do {
            $text = $letters[$n % 24].$text;
            $n = intdiv($n, 24) - 1;
        } while ($n >= 0);

        return $text;
    }

    /** Six digits that are not easy to guess. */
    public static function newPin(): string
    {
        do {
            $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (in_array($pin, ['123456', '654321'], true) || count(array_unique(str_split($pin))) < 3);

        return $pin;
    }
}
