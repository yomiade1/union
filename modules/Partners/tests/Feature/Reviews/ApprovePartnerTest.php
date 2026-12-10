<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\AnswerReviewItem;
use Modules\Partners\Actions\ApprovePartner;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\ReviewDecision;
use Modules\Partners\Enums\ReviewItemResult;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Events\PartnerWentLive;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Notifications\PartnerLive;
use Modules\Partners\Notifications\SecondApprovalNeeded;
use Modules\Partners\Panels\Admin\Resources\ReviewResource\Pages\ReviewPartner;
use Modules\Partners\Reviews\TwoPersonRule;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-11 10:00', 'Africa/Lagos'));
    Notification::fake();
    app(UpdateSetting::class)->handle('system', 'partners.review.assignment', 'manual');
});

/**
 * A submitted partner whose round has every checklist item passed by $by.
 *
 * @param  array<string, mixed>  $attributes
 * @return array{0: Partner, 1: PartnerReview}
 */
function readyToApprove(Modules\Identity\Models\User $by, array $attributes = []): array
{
    $partner = test()->submittedPartner($attributes);
    $review = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();
    foreach (array_keys($review->checklist) as $key) {
        app(AnswerReviewItem::class)->handle($by, $review, $key, ReviewItemResult::Pass, null);
    }

    return [$partner->refresh(), $review->refresh()];
}

it('makes the partner live, fires PartnerWentLive and tells the business with the brand name', function () {
    Event::fake([PartnerWentLive::class]);
    $reviewer = $this->asReviewer();
    [$partner, $review] = readyToApprove($reviewer);

    Livewire::test(ReviewPartner::class, ['record' => $review->ulid])
        ->callAction('approve')
        ->assertRedirect();

    $partner->refresh();
    expect($partner->status)->toBe(PartnerStatus::Live)
        ->and($partner->went_live_at)->not->toBeNull()
        ->and($partner->review_due_at)->toBeNull()
        ->and($review->refresh()->status)->toBe(ReviewStatus::Decided)
        ->and($review->decision)->toBe(ReviewDecision::Approved)
        ->and($review->decided_by)->toBe($reviewer->id);
    Event::assertDispatched(PartnerWentLive::class, fn (PartnerWentLive $e): bool => $e->partnerId === $partner->id);
    Notification::assertSentOnDemand(PartnerLive::class, function (PartnerLive $n, array $channels, object $notifiable) use ($partner): bool {
        $mail = $n->toMail($notifiable);

        return $notifiable->routes['mail'] === $partner->contact_email && str_contains($mail->subject, (string) brand('name'));
    });

    $entry = AuditEntry::query()->where('action', 'partners.review.approved')->sole();
    expect($entry->meta)->toEqualCanonicalizing(['partner' => $partner->ulid, 'round' => 1, 'items_ok' => count($review->checklist), 'two_person' => false]);
});

it('refuses an unanswered or failed item', function () {
    $reviewer = $this->asReviewer();
    $partner = $this->submittedPartner();
    $review = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();

    expect(fn () => app(ApprovePartner::class)->handle($reviewer, $review))->toThrow(ValidationException::class);

    [, $review] = readyToApprove($reviewer, ['trading_name' => 'Second Shop']);
    app(AnswerReviewItem::class)->handle($reviewer, $review, 'deal_fair', ReviewItemResult::Fail, 'Not clear enough.');
    try {
        app(ApprovePartner::class)->handle($reviewer, $review);
        $this->fail('Expected a refusal.');
    } catch (ValidationException $e) {
        expect($e->errors()['review'][0])->toBe('Answer every checklist item with Pass before approving.');
    }
});

it('refuses while a needed task is open, naming it', function () {
    $reviewer = $this->asReviewer();
    [$partner, $review] = readyToApprove($reviewer);
    PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'cac')->update(['status' => RequirementStatus::Submitted->value]);

    try {
        app(ApprovePartner::class)->handle($reviewer, $review);
        $this->fail('Expected a refusal.');
    } catch (ValidationException $e) {
        expect($e->errors()['review'][0])->toContain('CAC registration');
    }
    expect($partner->refresh()->status)->toBe(PartnerStatus::InReview);
});

it('refuses when the agreement in force is not signed', function () {
    $reviewer = $this->asReviewer();
    [$partner, $review] = readyToApprove($reviewer);
    // A new version comes into force that the partner has not signed.
    (new Modules\Partners\Models\Agreement)->forceFill([
        'type' => 'partner', 'version' => '2.0', 'summary' => ['en' => 'Updated terms.'], 'body' => ['en' => '## 1. Deals'],
        'changes' => [], 'effective_at' => now()->subHour()->setTimezone((string) config('app.timezone')),
        'requires_resign' => true, 'published_at' => now()->subDays(20),
    ])->save();

    expect(fn () => app(ApprovePartner::class)->handle($reviewer, $review))->toThrow(ValidationException::class, 'The business has not signed the agreement in force.');
});

it('needs two different people for a national brand', function () {
    Event::fake([PartnerWentLive::class]);
    $first = $this->asReviewer();
    $other = $this->staff(['core.admin.access', 'partners.applications.review', 'partners.reviews.decide']);
    [$partner, $review] = readyToApprove($first, ['type' => 'national_brand']);

    app(ApprovePartner::class)->handle($first, $review);
    expect($review->refresh()->status)->toBe(ReviewStatus::Open)
        ->and($review->first_approved_by)->toBe($first->id)
        ->and($partner->refresh()->status)->not->toBe(PartnerStatus::Live)
        ->and(AuditEntry::query()->where('action', 'partners.review.first_approved')->exists())->toBeTrue();
    Notification::assertSentTo($other, SecondApprovalNeeded::class);
    Notification::assertNotSentTo($first, SecondApprovalNeeded::class);

    expect(fn () => app(ApprovePartner::class)->handle($first, $review))->toThrow(ValidationException::class, 'Someone else must give the second approval.');

    app(ApprovePartner::class)->handle($other, $review);
    expect($partner->refresh()->status)->toBe(PartnerStatus::Live)
        ->and(AuditEntry::query()->where('action', 'partners.review.approved')->sole()->meta['two_person'])->toBeTrue();
    Event::assertDispatched(PartnerWentLive::class);
});

it('applies the two-person rule by type, tier and flag', function () {
    expect(TwoPersonRule::needed($this->partner(['type' => 'regulated'])))->toBeTrue()
        ->and(TwoPersonRule::needed($this->partner(['tier' => 'strategic'])))->toBeTrue()
        ->and(TwoPersonRule::needed($this->partner(['flags' => [['flag' => 'checks_not_found', 'at' => now()->toIso8601String(), 'detail' => []]]])))->toBeTrue()
        ->and(TwoPersonRule::needed($this->partner(['flags' => [['flag' => 'duplicate_name', 'at' => now()->toIso8601String(), 'detail' => []]]])))->toBeFalse()
        ->and(TwoPersonRule::needed($this->partner()))->toBeFalse();
});

it('refuses staff without partners.reviews.decide', function () {
    $reviewer = $this->asReviewer();
    [, $review] = readyToApprove($reviewer);
    $plain = $this->staff(['core.admin.access', 'partners.applications.review']);

    expect(fn () => app(ApprovePartner::class)->handle($plain, $review))->toThrow(AuthorizationException::class);
});
