<?php

declare(strict_types=1);

use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;

it('keeps review rounds inside their partner', function () {
    $this->assertCannotSeeAcrossPartners(PartnerReview::class, function (Partner $partner): PartnerReview {
        $round = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->max('round');

        return PartnerReview::factory()->create(['partner_id' => $partner->id, 'round' => ((int) $round) + 1, 'status' => 'decided']);
    });
});
