<?php

declare(strict_types=1);

use Modules\Offers\Models\Offer;
use Modules\Offers\Models\OfferVersion;
use Modules\Partners\Models\Partner;

it('keeps deals inside their partner', function () {
    $this->assertCannotSeeAcrossPartners(Offer::class, fn (Partner $partner): Offer => $this->offer($partner));
});

it('keeps deal versions inside their partner', function () {
    $n = 0;
    $this->assertCannotSeeAcrossPartners(OfferVersion::class, function (Partner $partner) use (&$n): OfferVersion {
        $n++;

        return OfferVersion::factory()->create(['offer_id' => $this->offer($partner)->id, 'partner_id' => $partner->id, 'version' => $n]);
    });
});
