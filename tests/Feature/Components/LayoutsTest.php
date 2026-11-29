<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\Actions\UpdateSetting;

it('gives every layout the language, theme, skip link, help regions and a branded title', function (string $layout) {
    app(UpdateSetting::class)->handle('system', 'brand.name', 'Union Deals');
    view()->addNamespace('test', base_path('tests/Fixtures/views'));
    Route::middleware('web')->get('/_test/layout', fn () => view('test::layout', ['layout' => $layout]));

    $html = (string) $this->get('/_test/layout')->assertOk()->getContent();

    expect($html)->toContain('<html lang="en-NG" data-theme="auto">')
        ->toContain('<a class="skip" href="#main">Skip to content</a>')
        ->toContain('<main id="main"')
        ->toContain('data-help="core.layout.')
        ->toMatch('#<script src="[^"]*livewire[^"]*" nonce="[^"]+"#')
        ->toMatch('/<title>Sample · Union Deals<\/title>/');
})->with(['app', 'flow', 'site', 'auth']);
