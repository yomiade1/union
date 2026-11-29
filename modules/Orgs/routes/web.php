<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Orgs\Http\Controllers\UnionApplicationController;

// The public union application (ORG-02). The POST counts against `public-form`.
Route::get('/unions/apply', [UnionApplicationController::class, 'create'])->name('orgs.apply');
Route::post('/unions/apply', [UnionApplicationController::class, 'store'])->middleware('throttle:public-form')->name('orgs.apply.store');
Route::get('/unions/apply/sent', [UnionApplicationController::class, 'sent'])->name('orgs.apply.sent');
