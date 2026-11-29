<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::get('/fixture-plain', fn () => 'plain')->name('fixture.plain');
