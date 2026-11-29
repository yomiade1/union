<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\InvitationController;
use Modules\Identity\Http\Controllers\SignIn\CodeController;
use Modules\Identity\Http\Controllers\SignIn\PhoneController;

// The link in the invitation email. Both requests carry the signed query string.
Route::middleware('signed')->group(function (): void {
    Route::get('/invitation/{user:ulid}', [InvitationController::class, 'show'])->name('identity.invitation.accept');
    Route::post('/invitation/{user:ulid}', [InvitationController::class, 'store'])->name('identity.invitation.store');
});

// Member sign-in with a phone number and a code (MEM-01). The limits live in the
// Actions, so these routes carry only the web group's throttle:web.
Route::middleware('guest')->group(function (): void {
    Route::get('/sign-in', [PhoneController::class, 'show'])->name('identity.sign_in');
    Route::post('/sign-in', [PhoneController::class, 'store'])->name('identity.sign_in.store');
    Route::get('/sign-in/code', [CodeController::class, 'show'])->name('identity.sign_in.code');
    Route::post('/sign-in/code', [CodeController::class, 'store'])->name('identity.sign_in.code.store');
});
Route::post('/sign-in/code/resend', [CodeController::class, 'resend'])->name('identity.sign_in.code.resend');
Route::post('/sign-in/code/whatsapp', [CodeController::class, 'whatsapp'])->name('identity.sign_in.code.whatsapp');
