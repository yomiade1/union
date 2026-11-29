<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

afterEach(function () {
    DB::prohibitDestructiveCommands(false);
    Model::shouldBeStrict();
});

function bootAsProduction(array $config = []): void
{
    app()->detectEnvironment(fn (): string => 'production');
    config(array_merge(['app.debug' => false, 'app.key' => 'base64:'.base64_encode(random_bytes(32))], $config));

    (new AppServiceProvider(app()))->boot();
}

it('refuses migrate:fresh in production', function () {
    bootAsProduction();

    $this->artisan('migrate:fresh', ['--force' => true])->assertFailed();
});

it('fails boot in production with debug on', function () {
    bootAsProduction(['app.debug' => true]);
})->throws(RuntimeException::class, 'APP_DEBUG');

it('fails boot in production without an app key', function () {
    bootAsProduction(['app.key' => '']);
})->throws(RuntimeException::class, 'APP_KEY');

it('fails boot in production without a hash key', function () {
    bootAsProduction(['platform.hash_key' => null]);
})->throws(RuntimeException::class);

it('keeps models strict outside production', function () {
    (new AppServiceProvider(app()))->boot();

    expect(Model::preventsLazyLoading())->toBeTrue()
        ->and(Model::preventsSilentlyDiscardingAttributes())->toBeTrue();
});

it('still refuses to discard attributes silently in production', function () {
    bootAsProduction();

    expect(Model::preventsLazyLoading())->toBeFalse()
        ->and(Model::preventsSilentlyDiscardingAttributes())->toBeTrue()
        ->and(url('/x'))->toStartWith('https://');
});
