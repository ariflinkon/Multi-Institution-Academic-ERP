<?php

namespace App\Http\Middleware;

use App\Exceptions\Refused;
use App\Services\Doors;
use App\Services\Hub;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chooses the institute and the person of this request. Everything after it sees only that institute. */
class SignedIn
{
    public function __construct(private readonly Doors $doors, private readonly Hub $hub) {}

    public function handle(Request $request, Closure $next): Response
    {
        $login = $this->doors->find($request);
        if ($login === null) {
            throw new Refused('SIGNED_OUT', 'আবার ঢুকুন।', 'Please sign in again.', 401);
        }
        $request->attributes->set('login', $login);
        $this->hub->refresh(Tenant::institute());
        // For the list of customers in the admin of the institute.
        Tenant::institute()->active_at?->gt(now()->subHour()) || Tenant::institute()->forceFill(['active_at' => now()])->saveQuietly();
        // The first PIN was printed on paper, so it opens nothing but the page that changes it.
        if (Tenant::member()->pin_first && $login->by_pin && ! $request->routeIs('session.*')) {
            throw new Refused('NEW_PIN', 'আগে নিজের পিন বানিয়ে নিন।', 'Choose your own PIN first.', 403);
        }
        if (Tenant::institute()->suspended_reason !== null && ! $request->isMethodSafe() && ! $request->routeIs('session.*')) {
            throw new Refused('SUSPENDED', 'এই অ্যাকাউন্টে নতুন এন্ট্রি বন্ধ রাখা হয়েছে। GeckoX সাপোর্টে যোগাযোগ করুন।', 'New entries are stopped for this account. Please contact GeckoX support.', 402);
        }
        if (! $request->isMethodSafe() && ! $request->routeIs('session.*') && ! Tenant::institute()->isRunning()) {
            throw new Refused('PACKAGE_ENDED', 'প্যাকেজের মেয়াদ শেষ। আগের সব তথ্য দেখা যাবে, নতুন এন্ট্রির জন্য নবায়ন করুন।', 'The package has ended. You can still see everything; renew to add new work.', 402);
        }

        // Guardians and students use the app or a browser as they like; the package counts for those who work there.
        // A package can be for the phone app only, or for the browser only. Reading and saving a copy is always possible.
        $app = $request->header('X-Academy-App') === '1';
        if (! $request->isMethodSafe() && ! $request->routeIs('session.*') && Tenant::member()->isStaff() && ! Tenant::institute()->runsOn($app ? 'android' : 'web')) {
            throw new Refused('PLATFORM', $app ? 'আপনার প্যাকেজ শুধু কম্পিউটার বা ব্রাউজারের জন্য। মোবাইল অ্যাপে লিখতে প্যাকেজ বদলান।' : 'আপনার প্যাকেজ শুধু মোবাইল অ্যাপের জন্য। কম্পিউটারে লিখতে প্যাকেজ বদলান।', $app ? 'Your package is for the browser. Change it to write in the phone app.' : 'Your package is for the phone app. Change it to write in the browser.', 402);
        }

        return $next($request);
    }

    public function terminate(): void
    {
        Tenant::use(null);
    }
}
