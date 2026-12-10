<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Models\ReviewRequest;

it('keeps change requests inside their partner', function () {
    $n = 0;
    $this->assertCannotSeeAcrossPartners(ReviewRequest::class, function (Partner $partner) use (&$n): ReviewRequest {
        $n++;
        $review = new PartnerReview;
        $review->forceFill(['partner_id' => $partner->id, 'round' => $n, 'status' => 'decided', 'sla_due_at' => Carbon::now()])->save();
        $request = new ReviewRequest;
        $request->forceFill([
            'partner_review_id' => $review->id,
            'partner_id' => $partner->id,
            'target' => 'task',
            'key' => 'cac',
            'note' => 'Upload the full certificate.',
        ])->save();

        return $request;
    });
});
