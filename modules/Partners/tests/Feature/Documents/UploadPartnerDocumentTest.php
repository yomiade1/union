<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Media\Media;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\UploadPartnerDocument;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Exceptions\DocumentRefused;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Support\PartnerRoles;

beforeEach(function () {
    Storage::fake('local');
});

function licencePartner(string $status = 'draft'): Partner
{
    $partner = test()->partner(['type' => 'regulated'], $status);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner;
}

function licenceRow(Partner $partner): PartnerRequirement
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'licence')->sole();
}

function nextYear(): CarbonImmutable
{
    return CarbonImmutable::today()->addYear();
}

it('stores the file privately under its purpose, never under the client name', function () {
    $partner = licencePartner();
    $owner = $this->partnerUser($partner);

    $media = app(UploadPartnerDocument::class)->handle($owner, licenceRow($partner), $this->documentUpload('pdf'), nextYear());

    expect($media->path)->toMatch('#^partner_document/\d{4}/\d{2}/[0-9a-z]{26}\.pdf$#')
        ->and($media->purpose)->toBe('partner_document')
        ->and($media->disk)->toBe(Media::PRIVATE_DISK)
        ->and($media->mime)->toBe('application/pdf')
        ->and($media->owner_type)->toBe((new PartnerRequirement)->getMorphClass())
        ->and($media->expires_at)->toBeNull()
        ->and(json_encode($media->toArray()))->not->toContain('Ngozi');
    Storage::disk('local')->assertExists($media->path);
});

it('marks the task sent with the file and the expiry date, and clears the note', function () {
    $partner = licencePartner();
    $owner = $this->partnerUser($partner);
    licenceRow($partner)->forceFill(['note' => 'The old licence has expired.', 'reminded_days' => 30])->save();

    $media = app(UploadPartnerDocument::class)->handle($owner, licenceRow($partner), $this->documentUpload('jpeg'), nextYear());

    $row = licenceRow($partner);
    expect($row->status)->toBe(RequirementStatus::Submitted)
        ->and($row->media_id)->toBe($media->id)
        ->and($row->expires_at?->toDateString())->toBe(nextYear()->toDateString())
        ->and($row->note)->toBeNull()
        ->and($row->reminded_days)->toBeNull()
        ->and($media->mime)->toBe('image/webp')
        ->and($media->path)->toEndWith('.webp');
});

it('needs an expiry date after today and within 10 years when the requirement expires', function (?CarbonImmutable $date) {
    $partner = licencePartner();
    $owner = $this->partnerUser($partner);

    try {
        app(UploadPartnerDocument::class)->handle($owner, licenceRow($partner), $this->documentUpload('pdf'), $date);
        $this->fail('Expected a validation error.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('expires_on');
    }
    expect(licenceRow($partner)->status)->toBe(RequirementStatus::Missing)
        ->and(Media::query()->count())->toBe(0);
})->with([
    'none' => [null],
    'today' => [CarbonImmutable::today()],
    'past' => [CarbonImmutable::today()->subDay()],
    'too far' => [CarbonImmutable::today()->addYears(10)->addDay()],
]);

it('keeps a replaced document for 90 days', function () {
    Carbon::setTestNow('2027-01-06 10:00');
    $partner = licencePartner();
    $owner = $this->partnerUser($partner);
    $first = app(UploadPartnerDocument::class)->handle($owner, licenceRow($partner), $this->documentUpload('pdf'), nextYear());

    $second = app(UploadPartnerDocument::class)->handle($owner, licenceRow($partner), $this->documentUpload('pdf'), nextYear());

    expect($first->refresh()->expires_at?->toDateString())->toBe('2027-04-06')
        ->and($second->refresh()->expires_at)->toBeNull()
        ->and(licenceRow($partner)->media_id)->toBe($second->id);
});

it('refuses a format the requirement does not take', function () {
    $this->requirementSet([['key' => 'menu', 'type' => 'document', 'group' => 'proof', 'rules' => ['formats' => ['pdf'], 'max_mb' => 5]]]);
    $partner = licencePartner();
    $owner = $this->partnerUser($partner);
    $row = PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'menu')->sole();

    expect(fn () => app(UploadPartnerDocument::class)->handle($owner, $row, $this->documentUpload('png'), null))
        ->toThrow(DocumentRefused::class);
    expect(Media::query()->count())->toBe(0);
});

it('is read-only once sent for review, and allowed again once live', function () {
    $partner = licencePartner('submitted');
    $owner = $this->partnerUser($partner);

    expect(fn () => app(UploadPartnerDocument::class)->handle($owner, licenceRow($partner), $this->documentUpload('pdf'), nextYear()))
        ->toThrow(LogicException::class);

    $partner->forceFill(['status' => 'live', 'went_live_at' => now()->subMonth()])->save();
    app(UploadPartnerDocument::class)->handle($owner, licenceRow($partner), $this->documentUpload('pdf'), nextYear());
    expect(licenceRow($partner)->status)->toBe(RequirementStatus::Submitted);
});

it('refuses a Cashier', function () {
    $partner = licencePartner();
    $cashier = $this->partnerUser($partner, PartnerRoles::CASHIER);

    expect(fn () => app(UploadPartnerDocument::class)->handle($cashier, licenceRow($partner), $this->documentUpload('pdf'), nextYear()))
        ->toThrow(AuthorizationException::class);
});

it('audits the upload without the file name', function () {
    $partner = licencePartner();
    $owner = $this->partnerUser($partner);

    $media = app(UploadPartnerDocument::class)->handle($owner, licenceRow($partner), $this->documentUpload('pdf'), nextYear());

    $entry = AuditEntry::query()->where('action', 'partners.document.uploaded')->sole();
    expect($entry->meta)->toMatchArray(['requirement' => 'licence', 'media' => $media->ulid, 'type' => 'pdf', 'partner' => $partner->ulid])
        ->and(json_encode([$entry->before, $entry->after, $entry->meta]))->not->toContain('Ngozi')->not->toContain('scan');
});
