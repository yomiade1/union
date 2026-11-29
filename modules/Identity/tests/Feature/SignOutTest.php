<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;
use Tests\Concerns\SignsInOnDevices;

uses(SignsInOnDevices::class);

beforeEach(function () {
    Route::middleware(['web', 'member-app'])->get('/_test/app', fn () => 'member app');
});

it('signs out one device: that browser is bounced on its next request and cannot resume', function () {
    $first = $this->signInOnDevice();
    $firstSession = $this->app['session']->driver()->all();
    $this->signInOnDevice(self::SAMSUNG_UA);
    $firstDevice = Device::query()->oldest('id')->first();

    $this->post("/app/me/security/devices/{$firstDevice->ulid}/sign-out")
        ->assertRedirect('/app/me/security')
        ->assertSessionHas('toast', 'Signed out of TECNO KI5k.');
    expect($firstDevice->refresh()->signed_out_at)->not->toBeNull()
        ->and($firstDevice->token_hash)->toBeNull();

    // The first browser, with its old session and cookies.
    $this->newBrowser(cookies: $first);
    $this->app['session']->driver()->put($firstSession);
    $this->get('/_test/app')
        ->assertRedirect('/sign-in')
        ->assertSessionHas('toast', 'You were signed out on this device.');
    $this->assertGuest();

    $this->newBrowser(cookies: $first);
    $this->get('/_test/app')->assertRedirect('/sign-in');
    $this->assertGuest();
});

it("cannot sign out another member's device", function () {
    $this->signInOnDevice(phone: '0805 412 7756');
    $other = Device::query()->sole();
    $this->signInOnDevice();

    $this->post("/app/me/security/devices/{$other->ulid}/sign-out")->assertForbidden();
    expect($other->refresh()->signed_out_at)->toBeNull();
});

it('signs out everywhere else and keeps this device', function () {
    $this->signInOnDevice();
    $this->signInOnDevice(self::SAMSUNG_UA, phone: '0803 412 7756');
    $this->signInOnDevice('Mozilla/5.0 (Windows NT 10.0; Win64; x64)');
    $member = User::query()->sole();
    $rememberBefore = $member->remember_token;

    $this->post('/app/me/security/sign-out-everywhere')
        ->assertRedirect('/app/me/security')
        ->assertSessionHas('toast', 'Signed out on all other devices.');

    $current = Device::query()->find(session('identity.device'));
    expect(Device::query()->whereNull('signed_out_at')->pluck('id')->all())->toBe([$current->id])
        ->and(Device::query()->whereNotNull('token_hash')->count())->toBe(1)
        ->and($member->refresh()->remember_token)->not->toBe($rememberBefore);
    $this->get('/_test/app')->assertOk();
});

it('signs out here: ends the session and forgets the token, keeps the device cookie', function () {
    $this->signInOnDevice();
    $device = Device::query()->sole();
    $this->forgetQueuedCookies();

    $response = $this->post('/sign-out')->assertRedirect('/sign-in');

    $this->assertGuest();
    expect($device->refresh()->signed_out_at)->not->toBeNull()
        ->and($device->token_hash)->toBeNull()
        ->and($response->getCookie('device_token', false)->getExpiresTime())->toBeLessThan(time())
        ->and($response->getCookie('device', false))->toBeNull();
});
