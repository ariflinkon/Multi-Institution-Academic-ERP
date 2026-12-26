<?php

use App\Http\Controllers\Api\PublicController;
use App\Http\Controllers\EntryController;
use App\Http\Controllers\MachineController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// Attendance machines. In front of the domain they call /iclock, which is a link to this app (docs/deploy-bn.md).
Route::withoutMiddleware([PreventRequestForgery::class])->controller(MachineController::class)->group(function (): void {
    foreach (['iclock/', ''] as $at) {
        Route::match(['get', 'post'], $at.'cdata', 'data')->middleware('throttle:240,1,machine');
        Route::match(['get', 'post'], $at.'getrequest', 'ask');
        Route::match(['get', 'post'], $at.'devicecmd', 'ask');
    }
});
// The payment company calls and sends people back here, sometimes with a form of its own.
Route::withoutMiddleware([PreventRequestForgery::class])->match(['get', 'post'], 'api/public/paid/{uuid}', [PublicController::class, 'paid'])->whereUuid('uuid');

Route::controller(EntryController::class)->group(function (): void {
    Route::get('login', 'login')->name('login');
    Route::get('sso', 'sso')->middleware('throttle:30,1,sso');
    Route::get('manifest.webmanifest', 'manifest');
    Route::get('sw.js', 'worker');
    Route::get('brand/{file}', 'brand')->where('file', '[0-9a-f]{32}\.(png|svg)');
    Route::get('mark/{colour}.svg', 'mark')->where('colour', '[0-9a-fA-F]{6}');
    Route::get('media/{institute}/{file}', 'media')->whereUuid('institute')->where('file', '[0-9a-f]{32}\.png');
    // Every other address is a page of the app. For everybody: /s/{name} a website, /r/{token} a receipt, /v/{token} a certificate, /m/{uuid} a marksheet, /c/{uuid} a card.
    Route::get('{any?}', 'app')->where('any', '(?!api/|site/|build/|fonts/).*');
});
