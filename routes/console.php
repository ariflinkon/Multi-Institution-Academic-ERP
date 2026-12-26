<?php

use App\Services\Hub;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::command('academy:messages')->everyMinute()->withoutOverlapping(10);
Schedule::command('academy:night')->dailyAt('02:20')->withoutOverlapping(60);
Schedule::command('academy:backup')->dailyAt('03:25')->withoutOverlapping(120);
// The link to the phone app shows only while a build is published under Releases of the website. A silent website changes nothing.
Schedule::call(function (): void {
    rescue(fn (): bool => Cache::forever('app:out', isset(app(Hub::class)->call('releases', [])['releases']['android'])), null, false);
})->name('academy:app')->everyTenMinutes();
