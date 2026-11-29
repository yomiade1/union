<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\ComponentGalleryController;

// The component gallery (DESIGN.md §5): staff with core.ui.view only.
Route::get('/admin/ui', ComponentGalleryController::class)->middleware('admin-ip')->name('core.ui.gallery');
