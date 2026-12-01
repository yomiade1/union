<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Partners\Http\Controllers\Partner\AgreementController;
use Modules\Partners\Http\Controllers\Partner\AgreementPdfController;
use Modules\Partners\Http\Controllers\Partner\BankAccountController;
use Modules\Partners\Http\Controllers\Partner\BrandLogoController;
use Modules\Partners\Http\Controllers\Partner\DocumentController;
use Modules\Partners\Http\Controllers\Partner\LocationExportController;
use Modules\Partners\Http\Controllers\Partner\LocationImportController;

/*
 * Partner portal controller routes (native multipart uploads, ADR-033), loaded inside the partner
 * panel's authenticated tenant group: names filament.partner.*, URLs /partner/{tenant}/...
 */
Route::post('/tasks/{key}/document', [DocumentController::class, 'store'])
    ->middleware('throttle:web')
    ->name('partners.documents.store');

// A document of one of the partner's tasks (S4.12): signed URLs only, valid 5 minutes, always an attachment.
Route::get('/documents/{requirement}', [DocumentController::class, 'show'])
    ->middleware('signed')
    ->name('partners.documents.show');

// The bank account (S4.17, ADR-043): saving needs the password again, so tries are limited per person.
Route::post('/bank-account', [BankAccountController::class, 'store'])
    ->middleware('throttle:bank-account')
    ->name('partners.bank.store');

Route::post('/bank-account/letter', [BankAccountController::class, 'letter'])
    ->middleware('throttle:bank-account')
    ->name('partners.bank.letter');

// A brand's logo (S4.18, ADR-041): a native multipart upload from the brand's edit page.
Route::post('/brands/{brand}/logo', [BrandLogoController::class, 'store'])
    ->middleware('throttle:web')
    ->name('partners.brands.logo');

// Bulk location import (S4.21): plain forms, so it works under the CSP and without JavaScript.
Route::post('/location-imports', [LocationImportController::class, 'store'])
    ->middleware('throttle:web')
    ->name('partners.locations.import');

Route::post('/location-imports/{import}/map', [LocationImportController::class, 'map'])
    ->middleware('throttle:web')
    ->name('partners.locations.import.map');

Route::post('/location-imports/{import}/save', [LocationImportController::class, 'save'])
    ->middleware('throttle:web')
    ->name('partners.locations.import.save');

Route::post('/location-imports/{import}/discard', [LocationImportController::class, 'discard'])
    ->middleware('throttle:web')
    ->name('partners.locations.import.discard');

// The locations as a CSV attachment (S4.21).
Route::get('/locations/export', LocationExportController::class)
    ->name('partners.locations.export');

// Signing the partner agreement (S4.23): a plain form, so the address and browser come from the signing request.
Route::post('/agreement/sign', [AgreementController::class, 'sign'])
    ->middleware('throttle:web')
    ->name('partners.agreements.sign');

// The signed copy of the agreement (S4.23): signed URLs only, valid 5 minutes, always an attachment.
Route::get('/agreement/copy/{acceptance}', [AgreementPdfController::class, 'show'])
    ->middleware('signed')
    ->name('partners.agreements.pdf');
