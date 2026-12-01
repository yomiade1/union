<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\SubmitPartnerForReview;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Events\PartnerSubmitted;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Notifications\ApplicationSubmitted;
use Modules\Partners\Support\PartnerRoles;

function readyPartner(): Partner
{
    test()->handleEveryTask();
    $partner = test()->partner();
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner;
}

function finishAll(Partner $partner): void
{
    PartnerRequirement::query()->where('partner_id', $partner->id)->update(['status' => RequirementStatus::Passed->value]);
}

it('is refused while needed tasks are left, naming them', function () {
    $partner = readyPartner();
    $owner = $this->partnerUser($partner);
    PartnerRequirement::query()->where('partner_id', $partner->id)->whereNotIn('requirement_key', ['owner', 'cac'])
        ->update(['status' => RequirementStatus::Passed->value]);

    try {
        app(SubmitPartnerForReview::class)->handle($owner, $partner);
        $this->fail('Expected a validation error.');
    } catch (ValidationException $e) {
        expect($e->errors()['checklist'][0])->toContain('Business owner or director')->toContain('CAC registration');
    }
    expect($partner->refresh()->status)->toBe(PartnerStatus::Draft);
});

it('sends the partner for review with a due date that skips the weekend, an email and an event', function () {
    Notification::fake();
    Event::fake([PartnerSubmitted::class]);
    $this->travelTo(Carbon::parse('2027-01-08 10:00', 'Africa/Lagos')); // a Friday
    $partner = readyPartner();
    $owner = $this->partnerUser($partner);
    finishAll($partner);

    app(SubmitPartnerForReview::class)->handle($owner, $partner);

    $partner->refresh();
    expect($partner->status)->toBe(PartnerStatus::Submitted)
        ->and($partner->submitted_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($partner->review_due_at?->timezone('Africa/Lagos')->format('D Y-m-d H:i'))->toBe('Tue 2027-01-12 17:00')
        ->and(AuditEntry::query()->where('action', 'partners.partner.submitted')->exists())->toBeTrue();

    Notification::assertSentOnDemand(ApplicationSubmitted::class, function (ApplicationSubmitted $n, array $channels, object $notifiable) use ($partner): bool {
        return $notifiable->routes['mail'] === $partner->contact_email
            && str_contains((string) $n->toMail($notifiable)->render(), "Thanks. We'll review your application within 2 working days.");
    });
    Event::assertDispatched(PartnerSubmitted::class, fn (PartnerSubmitted $e): bool => $e->partnerId === $partner->id);
});

it('lets a Business manager send, and refuses a Cashier and another partner', function () {
    Notification::fake();
    $partner = readyPartner();
    finishAll($partner);
    $other = $this->partner(['trading_name' => 'Other Pharmacy']);

    foreach ([$this->partnerUser($partner, PartnerRoles::CASHIER), $this->partnerUser($other)] as $refused) {
        expect(fn () => app(SubmitPartnerForReview::class)->handle($refused, $partner))->toThrow(AuthorizationException::class);
    }

    app(SubmitPartnerForReview::class)->handle($this->partnerUser($partner, PartnerRoles::MANAGER), $partner);
    expect($partner->refresh()->status)->toBe(PartnerStatus::Submitted);
});

it('refuses a second send', function () {
    Notification::fake();
    $partner = readyPartner();
    $owner = $this->partnerUser($partner);
    finishAll($partner);
    app(SubmitPartnerForReview::class)->handle($owner, $partner);

    expect(fn () => app(SubmitPartnerForReview::class)->handle($owner, $partner->refresh()))->toThrow(ValidationException::class);
    Notification::assertSentOnDemandTimes(ApplicationSubmitted::class, 1);
});
