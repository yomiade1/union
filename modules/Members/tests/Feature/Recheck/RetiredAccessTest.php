<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Support\MemberAccess;

beforeEach(function () {
    $this->tree = $this->organisationTree();
});

it('confirms a retired member while retired access is on, lapses them when off and restores them when back on', function () {
    $member = $this->joinedMember('retired', $this->tree['branch']);
    $user = $member->user()->firstOrFail();
    $standing = function () use ($user): MemberStanding {
        MemberAccess::forget($user);

        return MemberAccess::standing($user);
    };

    expect($standing())->toBe(MemberStanding::Verified);

    app(UpdateSetting::class)->handle('system', 'members.retired_access', false, $this->tree['union']);
    expect($standing())->toBe(MemberStanding::Lapsed);

    app(UpdateSetting::class)->handle('system', 'members.retired_access', true, $this->tree['union']);
    expect($standing())->toBe(MemberStanding::Verified)
        ->and($member->refresh()->status)->toBe(MemberStatus::Retired);
});

it('shows the card to a retired member only while retired access is on', function () {
    $member = $this->joinedMember('retired', $this->tree['branch']);
    $this->asMember($member->user()->firstOrFail());

    $this->get('/app/card')->assertOk()->assertSee('Retired member');

    app(UpdateSetting::class)->handle('system', 'members.retired_access', false, $this->tree['union']);
    $this->get('/app/card')->assertOk()->assertDontSee('class="mcard"', false)
        ->assertSee('Your card has stopped.');
    $this->get('/app/card/offline')->assertNotFound();
});
