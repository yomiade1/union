<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::get('/fixture-rota', fn () => 'rota')->name('fixture.rota');
