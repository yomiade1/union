<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\AppIconController;
use Modules\Core\Http\Controllers\ComponentGalleryController;
use Modules\Core\Http\Controllers\LocaleController;
use Modules\Core\Http\Controllers\ServiceWorkerController;
use Modules\Core\Http\Controllers\ThemeModeController;
use Modules\Core\Http\Controllers\WebManifestController;

// The component gallery (DESIGN.md §5): staff with core.ui.view only.
Route::get('/admin/ui', ComponentGalleryController::class)->middleware('admin-ip')->name('core.ui.gallery');

// Language choice (SetLocale): allowed codes only, back to the same host.
Route::get('/locale/{code}', LocaleController::class)->where('code', '[a-z]{2,3}')->name('core.locale');
Route::get('/locale', LocaleController::class)->name('core.locale.query');

// Light, dark or follow the device (Me → Appearance), for a person or a guest.
Route::post('/theme', ThemeModeController::class)->name('core.theme');

// The installable app (PWA): manifest and icons from brand settings, the service worker and its offline page.
Route::get('/manifest.webmanifest', WebManifestController::class)->name('core.manifest');
Route::get('/app-icon.svg', [AppIconController::class, 'svg'])->name('core.app_icon');
Route::get('/app-icon-{size}.png', [AppIconController::class, 'png'])->where('size', '192|512')->name('core.app_icon.png');
Route::get('/sw.js', ServiceWorkerController::class)->name('core.service_worker');
Route::view('/offline', 'core::offline')->name('core.offline');

// The installer (InstallWizard): only until setup has finished (EnsureInstalled answers 404 after).
Route::view('/install', 'core::install.page')->middleware('throttle:install')->name('core.install');
