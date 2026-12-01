<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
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
