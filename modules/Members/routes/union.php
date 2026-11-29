<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Members\Http\Controllers\Union\MemberListUploadController;
use Modules\Members\Http\Controllers\Union\PayslipController;

/*
 * Union portal routes (ADR-033): loaded inside the union panel's authenticated
 * tenant group, so names start `filament.union.` and URLs `/union/{tenant}/`.
 */
Route::post('/member-lists', [MemberListUploadController::class, 'store'])
    ->middleware('throttle:web')
    ->name('members.lists.upload');

// A payslip photo for the review page (S3.09): signed URLs only, valid 5 minutes.
Route::get('/payslips/{verification}', [PayslipController::class, 'show'])
    ->middleware('signed')
    ->name('members.payslips.show');
