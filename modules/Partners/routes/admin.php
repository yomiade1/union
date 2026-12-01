<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Partners\Http\Controllers\Admin\AgreementPdfController;
use Modules\Partners\Http\Controllers\Admin\PartnerDocumentController;

/*
 * Admin panel controller routes, loaded inside the admin panel's authenticated routes (sign-in,
 * MFA and the IP allowlist): names filament.admin.*, URLs /admin/...
 */

// A partner's task document for staff with partners.checks.view (S4.12): signed, 5 minutes, attachment.
Route::get('/partner-documents/{requirement}', [PartnerDocumentController::class, 'show'])
    ->middleware('signed')
    ->name('partners.documents.staff');

// A partner's signed agreement copy for staff with partners.partners.view (S4.23): signed, 5 minutes, attachment.
Route::get('/partner-agreements/{acceptance}', [AgreementPdfController::class, 'show'])
    ->middleware('signed')
    ->name('partners.agreements.staff_pdf');
