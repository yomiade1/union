<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Tests\Concerns\SignsInOnDevices;

uses(SignsInOnDevices::class);

beforeEach(function () {
    Route::middleware(['web', 'member-app'])->get('/_test/app', fn () => 'member app');
});

it('signs the member back in on a new session with both cookies', function () {
    $cookies = $this->signInOnDevice();
    $member = User::query()->sole();

    $this->newBrowser(cookies: $cookies);
    $this->get('/_test/app')->assertOk()->assertSee('member app');

    expect(auth()->id())->toBe($member->id)
        ->and(session('identity.resumed'))->toBeTrue()
        ->and(session('identity.device'))->not->toBeNull();
});

it('does not resume after the trusted days', function () {
    $cookies = $this->signInOnDevice();
    $this->travel(91)->days();

    $this->newBrowser(cookies: $cookies);
    $this->get('/_test/app')->assertRedirect('/sign-in');
    $this->assertGuest();
});

it('does not resume with a wrong token, and forgets the token cookie', function () {
    $cookies = $this->signInOnDevice();

    $this->newBrowser(cookies: ['device' => $cookies['device'], 'device_token' => str_repeat('x', 64)]);
    $response = $this->get('/_test/app')->assertRedirect('/sign-in');

    $this->assertGuest();
    $forgotten = $response->getCookie('device_token', false);
    expect($forgotten)->not->toBeNull()
        ->and($forgotten->getExpiresTime())->toBeLessThan(time());
});

it('does not resume a suspended member', function () {
    $cookies = $this->signInOnDevice();
    User::query()->sole()->forceFill(['status' => UserStatus::Suspended])->save();

    $this->newBrowser(cookies: $cookies);
    $this->get('/_test/app')->assertRedirect('/sign-in');
    $this->assertGuest();
});
