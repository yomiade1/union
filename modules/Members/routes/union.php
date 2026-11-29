<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Members\Http\Controllers\Union\MemberListUploadController;

/*
 * Union portal routes (ADR-033): loaded inside the union panel's authenticated
 * tenant group, so names start `filament.union.` and URLs `/union/{tenant}/`.
 */
Route::post('/member-lists', [MemberListUploadController::class, 'store'])
    ->middleware('throttle:web')
    ->name('members.lists.upload');
