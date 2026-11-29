<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Enums\UserStatus;

beforeEach(function () {
    Route::middleware(['web', 'member-app'])->get('/_test/member-only', fn () => 'ok');
});

it('sends a guest to the sign-in screen', function () {
    $this->get('/_test/member-only')->assertRedirect('/sign-in');
});

it('refuses staff', function () {
    $this->actingAs($this->staff())->get('/_test/member-only')->assertForbidden();
});

it('signs out a suspended member with the message', function () {
    $member = $this->member(['status' => UserStatus::Suspended]);

    $this->actingAs($member)->get('/_test/member-only')
        ->assertRedirect('/sign-in')
        ->assertSessionHasErrors(['phone' => 'Your account is paused. Contact us to find out why.']);

    $this->assertGuest();
});

it('lets an active member in', function () {
    // S2.06: the member-app group also checks the device, so the member signs in through SignInMember.
    $this->asMember();

    $this->get('/_test/member-only')->assertOk()->assertSee('ok');
});
