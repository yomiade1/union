<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\InvitationController;

// The link in the invitation email. Both requests carry the signed query string.
Route::middleware('signed')->group(function (): void {
    Route::get('/invitation/{user:ulid}', [InvitationController::class, 'show'])->name('identity.invitation.accept');
    Route::post('/invitation/{user:ulid}', [InvitationController::class, 'store'])->name('identity.invitation.store');
});
