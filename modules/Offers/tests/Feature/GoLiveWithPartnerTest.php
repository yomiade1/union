<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Modules\Offers\Models\OfferVersion;
use Modules\Partners\Actions\ApprovePartner;
use Modules\Partners\Models\PartnerReview;

it('publishes the first deals when the partner is approved, and leaves drafts', function () {
    Notification::fake();
    $partner = $this->submittedPartner();
    $sent = $this->offer($partner, ['meta' => ['with_application' => true]], 'in_review');
    $draft = $this->offer($partner, [], 'draft');
    $review = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();
    foreach ($review->checklist as $key => $answer) {
        $review->checklist = [...$review->checklist, $key => ['result' => 'pass', 'note' => '']];
    }
    $review->save();
    $staff = $this->asReviewer();

    app(ApprovePartner::class)->handle($staff, $review->refresh());

    expect($partner->refresh()->status->value)->toBe('live')
        ->and($sent->refresh()->status->value)->toBe('live')
        ->and($sent->approved_by)->toBe($staff->id)
        ->and(OfferVersion::query()->withoutGlobalScopes()->where('offer_id', $sent->id)->count())->toBe(1)
        ->and($draft->refresh()->status->value)->toBe('draft');
});
