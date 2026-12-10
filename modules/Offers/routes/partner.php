<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Offers\Http\Controllers\Partner\PreviewController;

/*
 * Offers partner portal routes, loaded inside the partner panel's authenticated tenant group: names
 * filament.partner.*, URLs /partner/{tenant}/...
 */

// The member preview of a deal in the builder (S5.13): framed only by our own pages.
Route::get('/deals/{offer}/preview', PreviewController::class)->name('offers.preview');
