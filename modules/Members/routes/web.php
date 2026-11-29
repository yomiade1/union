<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Members\Http\Controllers\TabController;
use Modules\Members\Http\Controllers\WelcomeController;

// Welcome and language (prototype "Welcome and language"). Signed-in people go to /app.
Route::get('/welcome', WelcomeController::class)->middleware('guest')->name('members.welcome');

// The member app's five tabs (prototype tab bar). M3 fills them.
Route::middleware('member-app')->group(function (): void {
    Route::get('/app', [TabController::class, 'home'])->name('members.home');
    Route::get('/app/deals', [TabController::class, 'deals'])->name('members.deals');
    Route::get('/app/card', [TabController::class, 'card'])->name('members.card');
    Route::get('/app/wallet', [TabController::class, 'wallet'])->name('members.wallet');
    Route::get('/app/me', [TabController::class, 'me'])->name('members.me');
});
