<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\AssertionFailedError;

test('assertQueryCountBelow passes when the count is within the limit', function () {
    $this->assertQueryCountBelow(2, function () {
        DB::select('select 1');
        DB::select('select 2');
    });
});

test('assertQueryCountBelow fails with the list of queries when over the limit', function () {
    expect(fn () => $this->assertQueryCountBelow(1, function () {
        DB::select('select 1');
        DB::select('select 2');
    }))->toThrow(AssertionFailedError::class, 'select 2');
});

test('models are strict in tests', function () {
    expect(Illuminate\Database\Eloquent\Model::preventsLazyLoading())->toBeTrue()
        ->and(Illuminate\Database\Eloquent\Model::preventsSilentlyDiscardingAttributes())->toBeTrue()
        ->and(Illuminate\Database\Eloquent\Model::preventsAccessingMissingAttributes())->toBeTrue();
});
