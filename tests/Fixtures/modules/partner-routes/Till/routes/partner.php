<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::get('/fixture-till', fn () => 'till')->name('fixture.till');
