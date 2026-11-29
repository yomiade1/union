<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Actions\CheckAppPin;
use Modules\Identity\Exceptions\AppPinLocked;
use Modules\Identity\Models\User;
use Tests\Concerns\SignsInOnDevices;

uses(SignsInOnDevices::class);

beforeEach(function () {
    Route::middleware(['web', 'member-app'])->get('/_test/app', fn () => 'member app');
});

/**
 * Signs in, turns the PIN on, and starts a new browser that resumes the session.
 */
function resumeWithPin(object $test, string $pin = '4831'): User
{
    (function () use ($pin): void {
        $cookies = $this->signInOnDevice();
        $this->post('/app/me/security/pin', ['pin' => $pin, 'confirm' => $pin])->assertSessionHasNoErrors();
        $this->newBrowser(cookies: $cookies);
    })->call($test);

    return User::query()->sole();
}

it('asks a resumed session for the PIN, then opens the page asked for', function () {
    resumeWithPin($this);

    $this->get('/_test/app')->assertRedirect('/app/unlock');
    $this->get('/app/unlock')->assertOk()
        ->assertSee('Enter your app PIN')
        ->assertSee('data-help="identity.unlock"', false)
        ->assertSee('inputmode="numeric"', false)
        ->assertSee('autocomplete="off"', false)
        ->assertDontSee('one-time-code')
        ->assertSee('Forgot your PIN? Sign in with a code');

    $this->post('/app/unlock', ['pin' => '4831'])->assertRedirect('/_test/app');
    $this->get('/_test/app')->assertOk()->assertSee('member app');
});

it('asks again after the idle time, not before', function () {
    $this->signInOnDevice();
    $this->post('/app/me/security/pin', ['pin' => '4831', 'confirm' => '4831']);

    $this->travel(14)->minutes();
    $this->get('/_test/app')->assertOk();
    $this->travel(14)->minutes();
    $this->get('/_test/app')->assertOk();

    $this->travel(16)->minutes();
    $this->get('/_test/app')->assertRedirect('/app/unlock');
});

it('does not ask right after a code sign-in', function () {
    $cookies = $this->signInOnDevice();
    User::query()->sole()->forceFill(['app_pin_hash' => Hash::make('4831')])->save();

    $this->signInOnDevice(cookies: $cookies);
    $this->get('/_test/app')->assertOk();
});

it('says how many tries are left after a wrong PIN', function () {
    resumeWithPin($this);

    $this->from('/app/unlock')->post('/app/unlock', ['pin' => '1357'])
        ->assertRedirect('/app/unlock')
        ->assertSessionHasErrors(['pin' => 'That PIN is not right. You have 4 tries left.']);
    $this->get('/_test/app')->assertRedirect('/app/unlock');
});

it('locks the PIN for 15 minutes after the fifth wrong PIN', function () {
    resumeWithPin($this);
    $this->get('/_test/app')->assertRedirect('/app/unlock');

    foreach (range(1, 4) as $try) {
        $this->post('/app/unlock', ['pin' => '1357']);
    }
    $this->post('/app/unlock', ['pin' => '1357'])
        ->assertSessionHasErrors(['pin' => "You've tried too many times. Wait 15 minutes, then try again."]);
    $this->post('/app/unlock', ['pin' => '4831'])->assertSessionHasErrors('pin');
    $this->get('/app/unlock')->assertOk()->assertSee('tried too many times', false)->assertSee('Forgot your PIN? Sign in with a code');

    $this->travel(15)->minutes();
    $this->travel(1)->seconds();
    $this->post('/app/unlock', ['pin' => '4831'])->assertSessionHasNoErrors()->assertRedirect('/_test/app');
});

it('signs out on forgot, and removes the PIN only after a code sign-in', function () {
    $member = resumeWithPin($this);
    $this->get('/_test/app');

    $this->post('/app/unlock/forgot')->assertRedirect('/sign-in');
    $this->assertGuest();
    expect(session('identity.reset_pin'))->toBeTrue()
        ->and($member->refresh()->app_pin_hash)->not->toBeNull();

    $this->travel(61)->seconds();
    $this->post('/sign-in', ['phone' => '0803 412 7756'])->assertRedirect('/sign-in/code');
    $sent = $this->fakeSms()->sent();
    preg_match('/your code is (\d+)\./', (string) end($sent)->text, $matches);

    $this->post('/sign-in/code', ['code' => $matches[1]])
        ->assertRedirect('/app/me/security/pin')
        ->assertSessionHas('toast', 'Set a new PIN.');
    expect($member->refresh()->app_pin_hash)->toBeNull()
        ->and(session('identity.reset_pin'))->toBeNull();
    $this->get('/app/me/security/pin')->assertOk()->assertDontSee('Current PIN');
});

it('never asks a member without a PIN', function () {
    $cookies = $this->signInOnDevice();
    $this->newBrowser(cookies: $cookies);

    $this->get('/_test/app')->assertOk()->assertSee('member app');
    $this->get('/app/unlock')->assertRedirect('/app');
});

it('does nothing when app PINs are turned off', function () {
    $cookies = $this->signInOnDevice();
    User::query()->sole()->forceFill(['app_pin_hash' => Hash::make('4831')])->save();
    app(UpdateSetting::class)->handle('system', 'identity.app_pin_enabled', false);

    $this->newBrowser(cookies: $cookies);
    $this->get('/_test/app')->assertOk()->assertSee('member app');
});

it('keeps the lock when the cache gives numbers back as strings, as Redis does', function () {
    $store = new class extends ArrayStore
    {
        public function get($key): mixed
        {
            $value = parent::get($key);

            return is_int($value) ? (string) $value : $value;
        }
    };
    $check = new CheckAppPin(new Repository($store), app('hash'));
    $member = $this->member();
    $member->forceFill(['app_pin_hash' => Hash::make('4831')])->save();

    foreach (range(1, 4) as $try) {
        expect($check->handle($member, '1357'))->toBeFalse();
    }
    expect(fn () => $check->handle($member, '1357'))->toThrow(AppPinLocked::class)
        ->and(fn () => $check->handle($member, '4831'))->toThrow(AppPinLocked::class)
        ->and($check->lockedFor($member))->toBe(15 * 60);
});
