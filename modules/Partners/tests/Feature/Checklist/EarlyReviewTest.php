<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\RequestEarlyReview;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\PartnerRequirement;

it('records an early review of a task that was sent, and audits it', function () {
    $partner = $this->partner();
    app(SyncPartnerRequirements::class)->handle($partner);
    $owner = $this->partnerUser($partner);
    $row = PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'cac')->sole();
    $row->forceFill(['status' => RequirementStatus::Submitted, 'submitted_at' => now()])->save();

    app(RequestEarlyReview::class)->handle($owner, $row);

    expect($row->refresh()->early_review_at)->not->toBeNull();
    $entry = AuditEntry::query()->where('action', 'partners.requirement.early_review')->sole();
    expect($entry->meta['requirement'])->toBe('cac');
});

it('refuses a task that is still missing', function () {
    $partner = $this->partner();
    app(SyncPartnerRequirements::class)->handle($partner);
    $owner = $this->partnerUser($partner);
    $row = PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'cac')->sole();

    expect(fn () => app(RequestEarlyReview::class)->handle($owner, $row))->toThrow(ValidationException::class);
    expect($row->refresh()->early_review_at)->toBeNull();
});
