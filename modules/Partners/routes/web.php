<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Partners\Http\Controllers\Apply\ApplicationController;
use Modules\Partners\Http\Controllers\Apply\ConfirmController;
use Modules\Partners\Http\Controllers\Apply\DuplicateController;

// The public partner application (S4.05, PTR-01). The page holds a password field: no-store.
// The POST counts against `public-form`. No URL carries personal data.
Route::middleware('cache.headers:no_store;private')->group(function (): void {
    Route::get('/partners/apply', [ApplicationController::class, 'create'])->name('partners.apply');
    Route::post('/partners/apply', [ApplicationController::class, 'store'])->middleware('throttle:public-form')->name('partners.apply.store');
});

// The duplicate check and "Join your team's account" (S4.07). The application waits in the session: no-store.
Route::middleware('cache.headers:no_store;private')->group(function (): void {
    Route::get('/partners/apply/check', [DuplicateController::class, 'show'])->name('partners.apply.duplicates');
    Route::post('/partners/apply/join', [DuplicateController::class, 'join'])->middleware('throttle:public-form')->name('partners.apply.join');
    Route::post('/partners/apply/different', [DuplicateController::class, 'different'])->middleware('throttle:public-form')->name('partners.apply.different');
    Route::get('/partners/apply/asked', [DuplicateController::class, 'asked'])->name('partners.apply.asked');
});
Route::get('/partners/apply/not-eligible', [ApplicationController::class, 'notEligible'])->name('partners.apply.not_eligible');

// Confirm email and phone by code (S4.06). Partner accounts only (ConfirmController::middleware); no-store.
Route::middleware('cache.headers:no_store;private')->prefix('/partners/confirm')->name('partners.confirm')->group(function (): void {
    Route::get('/', [ConfirmController::class, 'show']);
    Route::post('/email', [ConfirmController::class, 'checkEmail'])->name('.email');
    Route::post('/email/send', [ConfirmController::class, 'sendEmail'])->name('.email.send');
    Route::post('/phone', [ConfirmController::class, 'checkPhone'])->name('.phone');
    Route::post('/phone/send', [ConfirmController::class, 'sendPhone'])->name('.phone.send');
});
