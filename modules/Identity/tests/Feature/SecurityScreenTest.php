<?php

declare(strict_types=1);

use Modules\Identity\Enums\DeviceKind;
use Modules\Identity\Models\Device;
use Tests\Concerns\SignsInOnDevices;

uses(SignsInOnDevices::class);

it('needs a signed-in member', function () {
    $this->get('/app/me/security')->assertRedirect('/sign-in');
    $this->actingAs($this->staff())->get('/app/me/security')->assertForbidden();
});

it('lists this device with the badge and other devices with sign-out buttons', function () {
    $this->signInOnDevice(self::SAMSUNG_UA);
    $this->signInOnDevice();
    $samsung = Device::query()->where('label', 'SM-A055F')->sole();

    $response = $this->get('/app/me/security')
        ->assertOk()
        ->assertSee('Security and devices')
        ->assertSee("Where you're signed in")
        ->assertSee('This device')
        ->assertSee('TECNO KI5k · Active now')
        ->assertSee('SM-A055F')
        ->assertSee('Last used')
        ->assertSee('action="'.url("/app/me/security/devices/{$samsung->ulid}/sign-out").'"', false)
        ->assertSee('Sign out everywhere')
        ->assertSee("See a device you don't know?")
        ->assertDontSee('127.0.0.1');

    $html = (string) $response->getContent();
    expect(strpos($html, 'This device'))->toBeLessThan(strpos($html, 'SM-A055F'));
});

it('hides "Sign out everywhere" with one device', function () {
    $this->signInOnDevice();

    $this->get('/app/me/security')->assertOk()
        ->assertDontSee('action="'.url('/app/me/security/sign-out-everywhere').'"', false)
        ->assertDontSee('<button type="submit" class="btn btn-outline">', false);
});

it('has its help key', function () {
    $this->signInOnDevice();

    $this->get('/app/me/security')->assertSee('data-help="identity.security.devices"', false);
});

it('runs fewer than 8 queries with 10 devices', function () {
    $this->signInOnDevice();
    $current = Device::query()->sole();
    foreach (range(1, 9) as $i) {
        Device::query()->forceCreate([
            'user_id' => $current->user_id,
            'device_hash' => str_pad((string) $i, 64, '0'),
            'kind' => DeviceKind::Android,
            'label' => "Phone {$i}",
            'trusted_until' => now()->addDays(30),
            'last_seen_at' => now()->subDays($i),
        ]);
    }
    $this->get('/app/me/security')->assertOk();

    $this->assertQueryCountBelow(8, fn () => $this->get('/app/me/security')->assertOk()->assertSee('Phone 9'));
});

it('shows a date a member can read', function () {
    $this->travelTo(now()->setDate(2026, 10, 30)->setTime(9, 0));
    $this->signInOnDevice(self::SAMSUNG_UA);
    $this->travelTo(now()->setDate(2026, 11, 2)->setTime(9, 0));
    $this->signInOnDevice();

    $this->get('/app/me/security')->assertSee('Last used 30 Oct 2026');
});
