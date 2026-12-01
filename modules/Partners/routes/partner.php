<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Partners\Http\Controllers\Partner\BankAccountController;
use Modules\Partners\Http\Controllers\Partner\BrandLogoController;
use Modules\Partners\Http\Controllers\Partner\DocumentController;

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
