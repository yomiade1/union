<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\RejectPartner;
use Modules\Partners\Actions\StartAgain;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\RejectReason;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Notifications\PartnerRejected;
use Modules\Partners\Panels\Admin\Resources\ReviewResource\Pages\ReviewPartner;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-11 10:00', 'Africa/Lagos'));
    Notification::fake();
    app(UpdateSetting::class)->handle('system', 'partners.review.assignment', 'manual');
});

const REJECT_MESSAGE = 'We only list businesses that sell to the public. Yours sells to other businesses.';

it('needs a reason and a message', function () {
    $partner = $this->submittedPartner();
    $review = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();
    $this->asReviewer();

    Livewire::test(ReviewPartner::class, ['record' => $review->ulid])
        ->callAction('reject', data: ['reason' => '', 'message' => 'Too short'])
        ->assertHasActionErrors(['reason', 'message']);
    expect($partner->refresh()->status)->toBe(PartnerStatus::Submitted);
});

it('rejects with a date to start again and tells the business the reason and date', function () {
    $partner = $this->submittedPartner();
    $review = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();
    $this->asReviewer();

    Livewire::test(ReviewPartner::class, ['record' => $review->ulid])
        ->callAction('reject', data: ['reason' => 'not_eligible', 'message' => REJECT_MESSAGE])
        ->assertHasNoActionErrors()
        ->assertRedirect();

    $partner->refresh();
    expect($partner->status)->toBe(PartnerStatus::Rejected)
        ->and($partner->reapply_after->toDateString())->toBe('2027-02-10')
        ->and($review->refresh()->reason)->toBe(RejectReason::NotEligible)
        ->and($review->message)->toBe(REJECT_MESSAGE);
    Notification::assertSentOnDemand(PartnerRejected::class, function (PartnerRejected $n, array $channels, object $notifiable): bool {
        $html = (string) $n->toMail($notifiable)->render();

        return str_contains($html, 'We cannot list this kind of business') && str_contains($html, '10 February 2027') && str_contains($html, 'sells to other businesses');
    });
    $entry = AuditEntry::query()->where('action', 'partners.review.rejected')->sole();
    expect($entry->meta)->toEqualCanonicalizing(['partner' => $partner->ulid, 'round' => 1, 'reason' => 'not_eligible', 'note_set' => true])
        ->and(json_encode($entry->toArray()))->not->toContain('sells to other');
});

it('lets the business start again only from the date, keeping its tasks', function () {
    $partner = $this->submittedPartner();
    $review = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();
    app(RejectPartner::class)->handle($this->asReviewer(), $review, RejectReason::Incomplete, REJECT_MESSAGE);
    PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'cac')
        ->update(['status' => RequirementStatus::Failed->value, 'note' => 'Upload the full certificate.']);
    $owner = Modules\Identity\Models\User::query()->whereKey(PartnerUser::query()->where('partner_id', $partner->id)->value('user_id'))->sole();

    expect(fn () => app(StartAgain::class)->handle($owner, $partner->refresh()))->toThrow(ValidationException::class, 'You can start again on 10 February 2027.');

    $this->travelTo(Carbon::parse('2027-02-10 08:00', 'Africa/Lagos'));
    app(StartAgain::class)->handle($owner, $partner);

    expect($partner->refresh()->status)->toBe(PartnerStatus::Draft)
        ->and(PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'cac')->sole()->note)->toBe('Upload the full certificate.')
        ->and(AuditEntry::query()->where('action', 'partners.partner.started_again')->exists())->toBeTrue();
});

it('refuses staff without partners.reviews.decide', function () {
    $partner = $this->submittedPartner();
    $review = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();
    $plain = $this->staff(['core.admin.access', 'partners.applications.review']);

    expect(fn () => app(RejectPartner::class)->handle($plain, $review, RejectReason::Other, REJECT_MESSAGE))->toThrow(AuthorizationException::class);
});
