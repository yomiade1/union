<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\ComponentGalleryController;
use Modules\Core\Http\Controllers\LocaleController;

// The component gallery (DESIGN.md §5): staff with core.ui.view only.
Route::get('/admin/ui', ComponentGalleryController::class)->middleware('admin-ip')->name('core.ui.gallery');

// Language choice (SetLocale): allowed codes only, back to the same host.
Route::get('/locale/{code}', LocaleController::class)->where('code', '[a-z]{2,3}')->name('core.locale');
