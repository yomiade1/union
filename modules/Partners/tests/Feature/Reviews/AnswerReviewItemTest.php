<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Partners\Actions\AnswerReviewItem;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\ReviewItemResult;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Panels\Admin\Resources\ReviewResource\Pages\ReviewPartner;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-11 10:00', 'Africa/Lagos'));
    Notification::fake();
    app(UpdateSetting::class)->handle('system', 'partners.review.assignment', 'manual');
});

function openRound(): PartnerReview
{
    $partner = test()->submittedPartner();

    return PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();
}

it('saves pass and fail with who and when, and the first answer starts the review', function () {
    $review = openRound();
    $reviewer = $this->asReviewer();

    app(AnswerReviewItem::class)->handle($reviewer, $review, 'identity_confirmed', ReviewItemResult::Pass, null);
    app(AnswerReviewItem::class)->handle($reviewer, $review, 'deal_fair', ReviewItemResult::Fail, 'The limit is not clear.');

    $review->refresh();
    expect($review->checklist['identity_confirmed'])->toMatchArray(['result' => 'pass', 'by' => $reviewer->ulid])
        ->and($review->checklist['identity_confirmed']['at'])->toBe(now()->toIso8601String())
        ->and($review->checklist['deal_fair'])->toMatchArray(['result' => 'fail', 'note' => 'The limit is not clear.'])
        ->and($review->reviewer_id)->toBe($reviewer->id)
        ->and($review->started_at)->not->toBeNull()
        ->and($review->partner->status)->toBe(PartnerStatus::InReview);
});

it('saves on change from the workspace and shows the note error for a fail without one', function () {
    $review = openRound();
    $this->asReviewer();

    Livewire::test(ReviewPartner::class, ['record' => $review->ulid])
        ->set('answers.contact_reached.result', 'pass')
        ->assertHasNoErrors()
        ->set('answers.deal_fair.result', 'fail')
        ->assertHasErrors(['answers.deal_fair.note'])
        ->set('answers.deal_fair.note', 'Say how many times a member can use it.')
        ->assertHasNoErrors();

    $checklist = $review->refresh()->checklist;
    expect($checklist['contact_reached']['result'])->toBe('pass')
        ->and($checklist['deal_fair'])->toMatchArray(['result' => 'fail', 'note' => 'Say how many times a member can use it.']);
});

it('needs a note for a fail', function () {
    $review = openRound();
    $reviewer = $this->asReviewer();

    expect(fn () => app(AnswerReviewItem::class)->handle($reviewer, $review, 'deal_fair', ReviewItemResult::Fail, 'no'))
        ->toThrow(ValidationException::class);
    expect($review->refresh()->checklist['deal_fair']['result'])->toBeNull();
});

it('refuses an unknown key and a decided round', function () {
    $review = openRound();
    $reviewer = $this->asReviewer();

    expect(fn () => app(AnswerReviewItem::class)->handle($reviewer, $review, 'made_up', ReviewItemResult::Pass, null))
        ->toThrow(ValidationException::class);

    $review->forceFill(['status' => 'decided', 'decision' => 'rejected', 'decided_at' => now()])->save();
    expect(fn () => app(AnswerReviewItem::class)->handle($reviewer, $review, 'deal_fair', ReviewItemResult::Pass, null))
        ->toThrow(ValidationException::class);
});

it('refuses a round assigned to someone else', function () {
    $review = openRound();
    $owner = $this->staff(['core.admin.access', 'partners.applications.review']);
    $review->forceFill(['reviewer_id' => $owner->id, 'assigned_at' => now()])->save();
    $other = $this->asReviewer();

    expect(fn () => app(AnswerReviewItem::class)->handle($other, $review, 'deal_fair', ReviewItemResult::Pass, null))
        ->toThrow(AuthorizationException::class);

    $manager = $this->staff(['core.admin.access', 'partners.applications.review', 'partners.reviews.assign']);
    app(AnswerReviewItem::class)->handle($manager, $review, 'deal_fair', ReviewItemResult::Pass, null);
    expect($review->refresh()->checklist['deal_fair']['result'])->toBe('pass')->and($review->reviewer_id)->toBe($owner->id);
});
