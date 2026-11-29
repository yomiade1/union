<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;

it('shows a renamed brand on the card on the next request, with the mark from the short name', function () {
    $member = $this->joinedMember('verified', null, ['member_no' => 'XX-LA-000042', 'card_no' => 'K7QM2XPA9DRT4WNC']);
    $this->asMember($member->user()->firstOrFail());
    $this->get('/app/card')->assertOk();

    app(UpdateSetting::class)->handle('system', 'brand.name', 'Workers Plus');
    app(UpdateSetting::class)->handle('system', 'brand.short_name', 'Zed');

    $this->get('/app/card')->assertOk()
        ->assertSee('<span class="grow">Workers Plus</span>', false)
        ->assertSee('<span class="mark" aria-hidden="true">Z</span>', false);
});
