<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(LazilyRefreshDatabase::class)->in('Feature', '../modules/*/tests/Feature');
pest()->extend(TestCase::class)->in('Unit', '../modules/*/tests/Unit');
