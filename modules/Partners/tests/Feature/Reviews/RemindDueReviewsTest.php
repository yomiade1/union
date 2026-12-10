<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Modules\Partners\Jobs\RemindDueReviews;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Notifications\ReviewDueSoon;
use Modules\Partners\Notifications\ReviewOverdue;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-11 10:00', 'Africa/Lagos'));
    Notification::fake();
});

function reviewDueIn(int $minutes, ?int $reviewerId): PartnerReview
{
    $partner = test()->partner([], 'submitted');

    return PartnerReview::factory()->create(['partner_id' => $partner->id, 'sla_due_at' => now()->addMinutes($minutes), 'reviewer_id' => $reviewerId]);
}

it('reminds the reviewer once when a round is due soon', function () {
    $reviewer = $this->staff(['core.admin.access', 'partners.applications.review']);
    $soon = reviewDueIn(120, $reviewer->id);
    reviewDueIn(60 * 10, $reviewer->id);

    (new RemindDueReviews)->handle();
    (new RemindDueReviews)->handle();

    Notification::assertSentToTimes($reviewer, ReviewDueSoon::class, 1);
    Notification::assertSentTo($reviewer, ReviewDueSoon::class, fn (ReviewDueSoon $n): bool => $n->review === $soon->ulid);
    expect($soon->refresh()->reminded_at)->not->toBeNull();
});

it('tells the staff who assign reviews once when a round is overdue', function () {
    $reviewer = $this->staff(['core.admin.access', 'partners.applications.review']);
    $assigner = $this->staff(['core.admin.access', 'partners.reviews.assign']);
    $review = reviewDueIn(120, $reviewer->id);

    (new RemindDueReviews)->handle(); // due soon
    $this->travel(3)->hours();
    (new RemindDueReviews)->handle(); // overdue
    $this->travel(1)->hours();
    (new RemindDueReviews)->handle(); // nothing new

    Notification::assertSentToTimes($assigner, ReviewOverdue::class, 1);
    Notification::assertNotSentTo($reviewer, ReviewOverdue::class);
    Notification::assertSentToTimes($reviewer, ReviewDueSoon::class, 1);
    expect($review->refresh()->reminded_at->greaterThan($review->sla_due_at))->toBeTrue();
});

it('sends nothing for decided rounds', function () {
    $reviewer = $this->staff(['core.admin.access', 'partners.applications.review']);
    $assigner = $this->staff(['core.admin.access', 'partners.reviews.assign']);
    reviewDueIn(60, $reviewer->id)->forceFill(['status' => 'decided'])->save();
    reviewDueIn(-60, $reviewer->id)->forceFill(['status' => 'decided'])->save();

    (new RemindDueReviews)->handle();

    Notification::assertNothingSent();
});
