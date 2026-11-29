<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\AppPinController;
use Modules\Identity\Http\Controllers\InvitationController;
use Modules\Identity\Http\Controllers\SecurityController;
use Modules\Identity\Http\Controllers\SignIn\CodeController;
use Modules\Identity\Http\Controllers\SignIn\PhoneController;
use Modules\Identity\Http\Controllers\SignOutController;
use Modules\Identity\Http\Controllers\UnlockController;
use Modules\Identity\IdentityServiceProvider;

// The link in the invitation email. Both requests carry the signed query string.
Route::middleware('signed')->group(function (): void {
    Route::get('/invitation/{user:ulid}', [InvitationController::class, 'show'])->name('identity.invitation.accept');
    Route::post('/invitation/{user:ulid}', [InvitationController::class, 'store'])->name('identity.invitation.store');
});

// Member sign-in with a phone number and a code (MEM-01). The limits live in the
// Actions, so these routes carry only the web group's throttle:web.
Route::middleware('guest')->group(function (): void {
    Route::get('/sign-in', [PhoneController::class, 'show'])->middleware('offline.clear')->name('identity.sign_in');
    Route::post('/sign-in', [PhoneController::class, 'store'])->name('identity.sign_in.store');
    Route::get('/sign-in/code', [CodeController::class, 'show'])->middleware('offline.clear')->name('identity.sign_in.code');
    Route::post('/sign-in/code', [CodeController::class, 'store'])->name('identity.sign_in.code.store');
});
Route::post('/sign-in/code/resend', [CodeController::class, 'resend'])->name('identity.sign_in.code.resend');
Route::post('/sign-in/code/whatsapp', [CodeController::class, 'whatsapp'])->name('identity.sign_in.code.whatsapp');

// Member app: Me → Security and devices (MEM-11).
Route::middleware('member-app')->group(function (): void {
    Route::get('/app/me/security', [SecurityController::class, 'show'])->name('identity.security');
    Route::post('/app/me/security/devices/{device:ulid}/sign-out', [SecurityController::class, 'signOutDevice'])->name('identity.security.sign_out_device');
    Route::post('/app/me/security/sign-out-everywhere', [SecurityController::class, 'signOutEverywhere'])->name('identity.security.sign_out_everywhere');
    Route::get('/app/me/security/pin', [AppPinController::class, 'edit'])->name('identity.pin.edit');
    Route::post('/app/me/security/pin', [AppPinController::class, 'update'])->name('identity.pin.update');
    Route::post('/app/me/security/pin/remove', [AppPinController::class, 'destroy'])->name('identity.pin.destroy');
});

// The app PIN prompt sits outside `member-app`, so `app.pin` does not send it to
// itself. member.restore lets a trusted device that lands here directly resume first.
Route::middleware([IdentityServiceProvider::NO_STORE, 'member.restore', 'auth', 'member'])->group(function (): void {
    Route::get('/app/unlock', [UnlockController::class, 'show'])->name('identity.unlock');
    Route::post('/app/unlock', [UnlockController::class, 'store'])->name('identity.unlock.store');
    Route::post('/app/unlock/forgot', [UnlockController::class, 'forgot'])->name('identity.unlock.forgot');
});
// offline.clear (ADR-034): the service worker deletes the saved member card.
Route::post('/sign-out', SignOutController::class)->middleware(['offline.clear', 'auth'])->name('identity.sign_out');
