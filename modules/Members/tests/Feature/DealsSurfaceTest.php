<?php

declare(strict_types=1);

use Modules\Members\Contracts\DealsSurface;
use Modules\Members\Support\NoDealsYet;

it('binds the M3 placeholders until another surface is bound', function () {
    expect(app(DealsSurface::class))->toBeInstanceOf(NoDealsYet::class);
});

it('renders the placeholders on Deals, Home and Card', function () {
    $member = $this->joinedMember('verified', null, ['member_no' => 'XX-LA-000042']);
    $user = $member->user()->firstOrFail();
    $this->asMember($user);

    $this->get(route('members.deals'))->assertOk()->assertSee(__('members.deals.empty'));
    $this->get(route('members.card'))->assertOk()->assertSee(__('members.card.ready_empty'));
    $this->get(route('members.home'))->assertOk();
    expect(app(DealsSurface::class)->homeSection($user))->toBeNull()
        ->and(app(DealsSurface::class)->meRows($user))->toBe([]);
});
