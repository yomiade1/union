<?php

declare(strict_types=1);

use Modules\Partners\Actions\FlagPartner;
use Modules\Partners\Enums\PartnerFlag;

it('adds a flag with the time and detail', function () {
    $this->freezeTime();
    $partner = $this->partner();
    $other = $this->partner(['trading_name' => 'Mama Put Kitchen']);

    app(FlagPartner::class)->handle($partner, PartnerFlag::DuplicatePhone, ['partner' => $other->ulid, 'status' => 'draft']);

    $partner->refresh();
    expect($partner->flags)->toEqual([[
        'flag' => 'duplicate_phone',
        'at' => now()->toIso8601String(),
        'detail' => ['partner' => $other->ulid, 'status' => 'draft'],
    ]])->and($partner->hasFlag(PartnerFlag::DuplicatePhone))->toBeTrue()
        ->and($partner->hasFlag(PartnerFlag::DuplicateName))->toBeFalse();
});

it('stores the same flag once', function () {
    $partner = $this->partner();

    app(FlagPartner::class)->handle($partner, PartnerFlag::DuplicateName, ['score' => 91]);
    app(FlagPartner::class)->handle($partner, PartnerFlag::DuplicateName, ['score' => 95]);
    app(FlagPartner::class)->handle($partner, PartnerFlag::NewBusiness);

    $flags = $partner->refresh()->flags;
    expect($flags)->toHaveCount(2)
        ->and($flags[0]['detail'])->toEqual(['score' => 91])
        ->and($flags[1]['flag'])->toBe('new_business')
        ->and($flags[1]['detail'])->toEqual([]);
});

it('keeps no names in the detail', function () {
    $partner = $this->partner();
    $other = $this->partner(['trading_name' => 'Mama Put Kitchen']);

    app(FlagPartner::class)->handle($partner, PartnerFlag::DuplicateName, [
        'partner' => $other->ulid,
        'score' => 88.5,
        'name' => 'Mama Put Kitchen',
        'contact' => 'Ada Obi',
        'partners' => [$other->ulid, 'Mama Put'],
    ]);

    $detail = $partner->refresh()->flags[0]['detail'];
    expect($detail)->toEqual(['partner' => $other->ulid, 'score' => 88.5, 'partners' => [$other->ulid]])
        ->and(json_encode($partner->flags))->not->toContain('Mama')->not->toContain('Ada');
});
