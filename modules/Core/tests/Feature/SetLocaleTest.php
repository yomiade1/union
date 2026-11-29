<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Models\User;

beforeEach(function () {
    Route::middleware('web')->get('/_locale-probe', fn () => response(app()->getLocale()));
});

it('uses the signed-in user\'s language first', function () {
    $user = User::factory()->create(['locale' => 'yo']);

    $this->actingAs($user)->withCookie('locale', 'ha')->withHeader('Accept-Language', 'ig')
        ->get('/_locale-probe')->assertSee('yo');
});

it('uses the locale cookie next', function () {
    $this->withCookie('locale', 'ha')->withHeader('Accept-Language', 'ig')
        ->get('/_locale-probe')->assertSee('ha');
});

it('uses the best Accept-Language match next', function () {
    $this->withHeader('Accept-Language', 'fr-FR, ig-NG;q=0.8, en;q=0.5')
        ->get('/_locale-probe')->assertSee('ig');
});

it('uses the default language last', function () {
    app(UpdateSetting::class)->handle('system', 'core.default_locale', 'pcm');

    $this->withHeader('Accept-Language', 'fr-FR, de')->get('/_locale-probe')->assertSee('pcm');
});

it('ignores languages that are not switched on', function () {
    app(UpdateSetting::class)->handle('system', 'core.locales', ['en', 'yo']);

    $this->withCookie('locale', 'ha')->withHeader('Accept-Language', 'ig, yo;q=0.5')
        ->get('/_locale-probe')->assertSee('yo');
    $this->withCookie('locale', 'xx')->withHeader('Accept-Language', 'de')
        ->get('/_locale-probe')->assertSee('en');
});

it('sets the html lang attribute for the locale', function () {
    $this->withCookie('locale', 'en')->get('/')->assertSee('<html lang="en-NG"', false);
    $this->withCookie('locale', 'pcm')->get('/')->assertSee('<html lang="pcm"', false);
});

it('remembers a chosen language and goes back', function () {
    $this->withHeader('Referer', 'http://localhost/deals?page=2')->get('/locale/ha')
        ->assertRedirect('/deals?page=2')
        ->assertCookie('locale', 'ha');
});

it('saves a chosen language on the signed-in user', function () {
    $user = User::factory()->create(['locale' => 'en']);

    $this->actingAs($user)->get('/locale/ig')->assertRedirect('/');

    expect($user->fresh()?->locale)->toBe('ig');
});

it('refuses an unsupported language code', function () {
    $this->get('/locale/fr')->assertNotFound();
    $this->get('/locale/xyz')->assertNotFound();
});

it('never redirects to another host', function (string $referer) {
    $this->withHeader('Referer', $referer)->get('/locale/yo')->assertRedirect('/');
})->with([
    'https://evil.example/steal',
    'http://localhost//evil.example/steal',
    'javascript://localhost/alert(1)',
]);
