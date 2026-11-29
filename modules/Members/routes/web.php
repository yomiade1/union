<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Members\Http\Controllers\Join\ConsentController;
use Modules\Members\Http\Controllers\Join\ProveController;
use Modules\Members\Http\Controllers\Join\UnionController;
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

    // Joining (S3.01): find your union and branch (prototype "Find your union").
    Route::get('/app/join/union', [UnionController::class, 'show'])->name('members.join.union');
    Route::post('/app/join/union', [UnionController::class, 'choose'])->name('members.join.union.choose');
    Route::post('/app/join/branch', [UnionController::class, 'branch'])->name('members.join.branch');
    Route::post('/app/join/union/missing', [UnionController::class, 'missing'])
        ->middleware('throttle:public-form')->name('members.join.union_missing');

    // Joining (S3.10): prove membership (prototype "Prove membership") and choose messages ("Choose what we send you").
    Route::get('/app/join/prove', [ProveController::class, 'show'])->name('members.join.prove');
    Route::post('/app/join/prove', [ProveController::class, 'store'])->name('members.join.prove.store');
    Route::middleware('permissions-policy:camera=(self)')->group(function (): void {
        Route::get('/app/join/prove/payslip', [ProveController::class, 'showPayslip'])->name('members.join.payslip');
        Route::post('/app/join/prove/payslip', [ProveController::class, 'storePayslip'])->name('members.join.payslip.store');
    });
    Route::get('/app/join/consent', [ConsentController::class, 'show'])->name('members.join.consent');
    Route::post('/app/join/consent', [ConsentController::class, 'store'])->name('members.join.consent.store');
});
