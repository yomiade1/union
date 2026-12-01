<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->tree = $this->organisationTree();
});

it('sends a person with no member record from /app to the union picker', function () {
    $this->asMember();

    $this->get('/app')->assertRedirect('/app/join/union');
});

it('lets pending, rejected and confirmed members reach Home', function (string $status) {
    $this->asJoinedMember($status, $this->tree['branch']);

    $this->get('/app')->assertOk();
})->with(['pending', 'rejected', 'verified']);

it('closes confirmed-only pages to people who are not confirmed', function () {
    Route::middleware(['web', 'member-app', 'member.verified'])->get('/app/test-verified', fn () => 'members only');

    $this->asMember();
    $this->get('/app/test-verified')->assertForbidden();

    foreach (['pending', 'rejected', 'lapsed'] as $status) {
        $this->asJoinedMember($status, $this->tree['branch']);
        $this->get('/app/test-verified')->assertForbidden();
    }

    $this->asJoinedMember('verified', $this->tree['branch']);
    $this->get('/app/test-verified')->assertOk()->assertSee('members only');
});

it('lets a retired member through while the union allows retired access', function () {
    Route::middleware(['web', 'member-app', 'member.verified'])->get('/app/test-verified', fn () => 'members only');
    $this->asJoinedMember('retired', $this->tree['branch']);

    $this->get('/app/test-verified')->assertOk();
});
