<?php

declare(strict_types=1);

use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Support\PartnerContext;
use Modules\Partners\Support\PartnerContextMode;

it('keeps partners apart', function () {
    $this->assertCannotSeeAcrossPartners(Partner::class, fn (Partner $partner): Partner => $partner);
});

it('keeps partner brands apart', function () {
    $this->assertCannotSeeAcrossPartners(PartnerBrand::class, fn (Partner $partner): PartnerBrand => PartnerBrand::factory()->for($partner)->create());
});

it('keeps partner locations apart', function () {
    $this->assertCannotSeeAcrossPartners(PartnerLocation::class, fn (Partner $partner): PartnerLocation => PartnerLocation::factory()->for($partner)->create());
});

it('filters nothing with none, as in the console and queue', function () {
    $this->partner();
    $this->partner(['trading_name' => 'Mama Put Kitchen']);

    $context = app(PartnerContext::class);
    expect($context->mode())->toBe(PartnerContextMode::None)
        ->and($context->partnerId())->toBeNull()
        ->and(Partner::query()->count())->toBe(2)
        ->and(PartnerBrand::query()->count())->toBe(2);
});
