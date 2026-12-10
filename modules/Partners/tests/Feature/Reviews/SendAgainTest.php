<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\AnswerReviewItem;
use Modules\Partners\Actions\AssignReview;
use Modules\Partners\Actions\RequestChanges;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Actions\SubmitPartnerForReview;
use Modules\Partners\Data\ChangeItem;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\ReviewItemResult;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Models\ReviewRequest;

const SEND_AGAIN_FIELDS = ['legal_name' => 'Ade Pharmacy Limited', 'owner_name' => 'Adebayo Okafor', 'owner_role' => 'owner'];

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-11 10:00', 'Africa/Lagos'));
    Notification::fake();
    app(UpdateSetting::class)->handle('system', 'partners.review.assignment', 'manual');
});

function sendAgainRound(Partner $partner): PartnerReview
{
    return PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->where('status', ReviewStatus::Open)->sole();
}

function sendAgainOwner(Partner $partner): User
{
    return User::query()->whereKey(PartnerUser::query()->where('partner_id', $partner->id)->value('user_id'))->sole();
}

it('refuses to send again while a change request is open', function () {
    $partner = $this->submittedPartner(SEND_AGAIN_FIELDS);
    app(RequestChanges::class)->handle($this->asReviewer(), sendAgainRound($partner), [ChangeItem::field('website', 'Use your shop website.')]);

    expect(fn () => app(SubmitPartnerForReview::class)->handle(sendAgainOwner($partner), $partner->refresh()))
        ->toThrow(ValidationException::class, 'Change the highlighted items first.');
});

it('resolves a field request once the field changes', function () {
    $partner = $this->submittedPartner(SEND_AGAIN_FIELDS);
    app(RequestChanges::class)->handle($this->asReviewer(), sendAgainRound($partner), [ChangeItem::field('website', 'Use your shop website.')]);
    $owner = sendAgainOwner($partner);

    app(SaveBusinessField::class)->handle($owner, $partner->refresh(), PartnerField::OwnerName, 'Adebayo Okafor Jr');
    expect(ReviewRequest::openFor($partner)->count())->toBe(1);

    app(SaveBusinessField::class)->handle($owner, $partner, PartnerField::Website, 'https://shop.example.org');
    expect(ReviewRequest::openFor($partner)->count())->toBe(0)
        ->and(ReviewRequest::query()->withoutGlobalScopes()->sole()->resolved_at)->not->toBeNull();
});

it('opens round 2 with the earlier passes carried and keeps the reviewer', function () {
    $partner = $this->submittedPartner(SEND_AGAIN_FIELDS);
    $reviewer = $this->asReviewer();
    $review = sendAgainRound($partner);
    app(AssignReview::class)->assign($review, $reviewer, 'system');
    $first = array_key_first($review->checklist);
    app(AnswerReviewItem::class)->handle($reviewer, $review->refresh(), $first, ReviewItemResult::Pass, null);
    app(RequestChanges::class)->handle($reviewer, $review, [ChangeItem::field('website', 'Use your shop website.')]);

    $owner = sendAgainOwner($partner);
    app(SaveBusinessField::class)->handle($owner, $partner->refresh(), PartnerField::Website, 'https://shop.example.org');
    app(SubmitPartnerForReview::class)->handle($owner, $partner->refresh());

    $next = sendAgainRound($partner);
    expect($next->round)->toBe(2)
        ->and($next->checklist[$first]['result'])->toBe('pass')
        ->and($next->reviewer_id)->toBe($reviewer->id)
        ->and($partner->refresh()->review_due_at)->not->toBeNull();
});

it('gives round 2 to nobody when the earlier reviewer left', function () {
    $partner = $this->submittedPartner(SEND_AGAIN_FIELDS);
    $reviewer = $this->asReviewer();
    $review = sendAgainRound($partner);
    app(AssignReview::class)->assign($review, $reviewer, 'system');
    app(RequestChanges::class)->handle($reviewer, $review->refresh(), [ChangeItem::field('website', 'Use your shop website.')]);
    $reviewer->forceFill(['status' => UserStatus::Suspended])->save();

    $owner = sendAgainOwner($partner);
    app(SaveBusinessField::class)->handle($owner, $partner->refresh(), PartnerField::Website, 'https://shop.example.org');
    app(SubmitPartnerForReview::class)->handle($owner, $partner->refresh());

    expect(sendAgainRound($partner)->reviewer_id)->toBeNull();
});
