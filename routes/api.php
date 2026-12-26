<?php

use App\Http\Controllers\Api\OfficeController;
use App\Http\Controllers\Api\PublicController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\SyncController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------- the door
// Every limit has a name of its own, or all of them would count together. A whole school can share one address, so the limits are wide; a PIN has its own lock.
Route::get('door', [SessionController::class, 'door']);
Route::post('pin', [SessionController::class, 'pin'])->middleware('throttle:60,1,pin');
Route::post('enter', [SessionController::class, 'enter'])->middleware('throttle:20,1,enter');

// ---------------------------------------------------------------- everybody
Route::controller(PublicController::class)->prefix('public')->group(function (): void {
    Route::get('site/{slug}', 'site')->middleware('throttle:600,1,site');
    Route::get('photo/{slug}/{uuid}', 'photo')->whereUuid('uuid')->middleware('throttle:3000,1,photo');
    Route::post('result/{slug}', 'result')->middleware('throttle:60,1,result');
    Route::post('apply/{slug}', 'apply')->middleware('throttle:10,10,apply');
    Route::post('complain/{slug}', 'complain')->middleware('throttle:6,10,complain');
    Route::post('complaint/{slug}', 'complaint')->middleware('throttle:20,1,complaint');
    Route::get('receipt/{token}', 'receipt')->where('token', '[A-Za-z0-9]{24}')->middleware('throttle:120,1,receipt');
    Route::get('document/{token}', 'document')->where('token', '[A-Za-z0-9]{24}')->middleware('throttle:60,1,document');
    Route::get('marksheet/{uuid}', 'marksheet')->whereUuid('uuid')->middleware('throttle:60,1,marksheet');
    Route::get('card/{uuid}', 'card')->whereUuid('uuid')->middleware('throttle:60,1,card');
});

// ---------------------------------------------------------------- the institute
Route::middleware('signed-in')->group(function (): void {
    Route::controller(SessionController::class)->group(function (): void {
        Route::post('session/pin', 'newPin')->middleware('throttle:20,1,newpin')->name('session.pin');
        Route::post('session/leave', 'leave')->name('session.leave');
        Route::post('session/others', 'others')->name('session.others');
        Route::post('session/listen', 'listen')->name('session.listen');
        Route::get('institutes', 'institutes');
        Route::post('institutes', 'another')->middleware('throttle:10,60,another')->name('session.another');
        Route::post('institutes/switch', 'switch')->name('session.switch');
    });
    Route::controller(SyncController::class)->group(function (): void {
        Route::post('acts', 'acts');
        Route::get('feed', 'feed');
        Route::get('pulse', 'pulse');
        Route::get('news', 'news');
        Route::get('fetch', 'fetch');
        Route::get('family', 'family');
        // Paying what is owed stays possible when the package of the institute has ended.
        Route::post('pay', 'pay')->middleware('throttle:20,1,pay')->name('session.pay');
        Route::get('solution/{uuid}', 'solution')->whereUuid('uuid');
        Route::get('report/{name}', 'report');
        Route::get('morning', 'morning');
        Route::get('committee', 'committee');
        Route::get('missing/{exam}', 'missing')->whereUuid('exam');
        Route::get('weak/{paper}', 'weak')->whereUuid('paper');
        Route::get('student/{uuid}', 'student')->whereUuid('uuid');
        Route::get('sealed/{who}/{uuid}', 'sealed')->whereIn('who', ['student', 'member'])->whereUuid('uuid');
        Route::get('messages', 'messages');
        Route::get('words/{event}/{uuid}', 'words')->whereUuid('uuid');
        Route::get('seen/{uuid}', 'seen')->whereUuid('uuid');
        Route::get('complaints', 'complaints');
        Route::get('audits', 'audits');
        Route::get('logins', 'logins');
        // A lost phone can be put out also when the package is full or has ended.
        Route::post('logins/{id}/drop', 'drop')->whereNumber('id')->name('session.drop');
        Route::get('export/{table}', 'export');
    });
    Route::controller(OfficeController::class)->group(function (): void {
        Route::post('files', 'store');
        Route::get('files/{uuid}', 'show')->whereUuid('uuid');
        Route::post('logo', 'logo');
        Route::post('slug', 'slug');
        Route::post('domain', 'domain')->middleware('throttle:20,10,domain');
        Route::post('starter', 'starter');
        Route::post('delete', 'delete')->name('session.delete');
        Route::get('usage', 'usage');
        Route::post('referral', 'referral')->middleware('throttle:10,10,referral');
        Route::post('punches', 'punches');
    });
});
