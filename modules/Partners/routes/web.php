<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Partners\Http\Controllers\Apply\ApplicationController;

// The public partner application (S4.05, PTR-01). The page holds a password field: no-store.
// The POST counts against `public-form`. No URL carries personal data.
Route::middleware('cache.headers:no_store;private')->group(function (): void {
    Route::get('/partners/apply', [ApplicationController::class, 'create'])->name('partners.apply');
    Route::post('/partners/apply', [ApplicationController::class, 'store'])->middleware('throttle:public-form')->name('partners.apply.store');
});
Route::get('/partners/apply/not-eligible', [ApplicationController::class, 'notEligible'])->name('partners.apply.not_eligible');
