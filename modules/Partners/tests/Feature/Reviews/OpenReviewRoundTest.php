<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\OpenReviewRound;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\ReviewDecision;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Models\ReviewItem;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-11 10:00', 'Africa/Lagos'));
    $set = $this->requirementSet([], priority: 500);
    ReviewItem::factory()->create(['requirement_set_id' => $set->id, 'key' => 'identity_confirmed', 'label' => ['en' => 'Business is real'], 'sort' => 0]);
    ReviewItem::factory()->create(['requirement_set_id' => $set->id, 'key' => 'deal_fair', 'label' => ['en' => 'Deal is fair'], 'sort' => 1]);
});

it('opens round 1 with the due time when a partner is sent for review', function () {
    $partner = $this->submittedPartner();

    $review = PartnerReview::query()->where('partner_id', $partner->id)->sole();
    expect($review->round)->toBe(1)
        ->and($review->status)->toBe(ReviewStatus::Open)
        ->and($review->sla_due_at->equalTo($partner->review_due_at))->toBeTrue()
        ->and($review->checklist)->toHaveKeys(['identity_confirmed', 'deal_fair'])
        ->and($review->checklist['deal_fair']['result'])->toBeNull()
        ->and($review->allAnswered())->toBeFalse();
});

it('opens round 2 after changes and keeps the earlier passes', function () {
    $partner = $this->submittedPartner();
    $first = PartnerReview::query()->where('partner_id', $partner->id)->sole();
    $first->forceFill([
        'status' => ReviewStatus::Decided,
        'decision' => ReviewDecision::ChangesRequested,
        'decided_at' => now(),
        'checklist' => [
            'identity_confirmed' => ['result' => 'pass', 'note' => 'Matches CAC.', 'by' => 'x', 'at' => now()->toIso8601String()],
            'deal_fair' => ['result' => 'fail', 'note' => 'Unclear limit.', 'by' => 'x', 'at' => now()->toIso8601String()],
        ],
    ])->save();
    $partner->forceFill(['status' => PartnerStatus::Submitted])->save();

    $second = app(OpenReviewRound::class)->handle($partner);

    expect($second->round)->toBe(2)
        ->and($second->checklist['identity_confirmed']['result'])->toBe('pass')
        ->and($second->checklist['identity_confirmed']['note'])->toBe('Matches CAC.')
        ->and($second->checklist['deal_fair']['result'])->toBeNull();
});

it('keeps one open round: a second call returns it and the database refuses another', function () {
    $partner = $this->submittedPartner();
    $open = PartnerReview::query()->where('partner_id', $partner->id)->sole();

    expect(app(OpenReviewRound::class)->handle($partner)->id)->toBe($open->id);
    expect(fn () => PartnerReview::factory()->create(['partner_id' => $partner->id, 'round' => 2]))->toThrow(QueryException::class);
});

it('refuses a partner that is not submitted', function () {
    $partner = $this->partner();

    expect(fn () => app(OpenReviewRound::class)->handle($partner))->toThrow(LogicException::class);
    expect(PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->exists())->toBeFalse();
});

it('audits the round without free text', function () {
    $partner = $this->submittedPartner();

    $entry = AuditEntry::query()->where('action', 'partners.review.opened')->sole();
    expect($entry->meta)->toEqualCanonicalizing(['partner' => $partner->ulid, 'round' => 1])
        ->and($entry->actor_id)->toBeNull()
        ->and($entry->actor_label)->toBe('system');
});
