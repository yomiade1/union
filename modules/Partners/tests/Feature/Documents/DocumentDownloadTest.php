<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Media\PrivateFileResponse;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\UploadPartnerDocument;
use Modules\Partners\Http\Controllers\Partner\DocumentController;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Support\PartnerRoles;

beforeEach(function () {
    Storage::fake('local');
    $this->owned = test()->partner(['type' => 'regulated']);
    app(SyncPartnerRequirements::class)->handle($this->owned);
    $this->row = PartnerRequirement::query()->where('partner_id', $this->owned->id)->where('requirement_key', 'licence')->sole();
    $this->media = app(UploadPartnerDocument::class)->handle($this->partnerUser($this->owned), $this->row, $this->documentUpload('pdf'), now()->addYear()->toImmutable());
});

function partnerDocumentUrl(Partner $tenant, PartnerRequirement $row, int $minutes = DocumentController::URL_MINUTES): string
{
    return URL::temporarySignedRoute('filament.partner.partners.documents.show', now()->addMinutes($minutes), [
        'tenant' => $tenant->ulid,
        'requirement' => $row->ulid,
    ]);
}

function staffDocumentUrl(PartnerRequirement $row): string
{
    return URL::temporarySignedRoute('filament.admin.partners.documents.staff', now()->addMinutes(DocumentController::URL_MINUTES), [
        'requirement' => $row->ulid,
    ]);
}

it('lets a partner owner download it through a signed link, as an attachment that is never cached', function () {
    $this->asPartnerUser($this->owned);

    $response = $this->get(partnerDocumentUrl($this->owned, $this->row));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', PrivateFileResponse::CSP)
        ->assertHeader('Content-Disposition', 'attachment; filename=licence.pdf');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(substr($response->streamedContent(), 0, 5))->toBe('%PDF-');
});

it('refuses an unsigned or expired link', function () {
    $this->asPartnerUser($this->owned);

    $this->get(route('filament.partner.partners.documents.show', ['tenant' => $this->owned->ulid, 'requirement' => $this->row->ulid]))
        ->assertForbidden();

    $url = partnerDocumentUrl($this->owned, $this->row);
    $this->travel(6)->minutes();
    $this->get($url)->assertForbidden();
});

it('hides another partner\'s document and refuses a Cashier', function () {
    $other = $this->partner();
    $this->asPartnerUser($other);
    $this->get(partnerDocumentUrl($other, $this->row))->assertNotFound();

    $this->app['auth']->forgetGuards();
    $this->asPartnerUser($this->owned, PartnerRoles::CASHIER);
    $this->get(partnerDocumentUrl($this->owned, $this->row))->assertNotFound();
});

it('lets staff with partners.checks.view download it from the admin panel, and no one else', function () {
    $this->actingAs($this->staff(['core.admin.access', 'partners.checks.view']));
    $this->get(staffDocumentUrl($this->row))->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename=licence.pdf');

    $this->actingAs($this->staff(['core.admin.access', 'partners.partners.view']));
    $this->get(staffDocumentUrl($this->row))->assertNotFound();

    $this->get(route('filament.admin.partners.documents.staff', ['requirement' => $this->row->ulid]))->assertForbidden();
});

it('audits every download', function () {
    $this->asPartnerUser($this->owned);
    $this->get(partnerDocumentUrl($this->owned, $this->row))->assertOk();
    $this->actingAs($this->staff(['core.admin.access', 'partners.checks.view']));
    $this->get(staffDocumentUrl($this->row))->assertOk();

    $entries = AuditEntry::query()->where('action', 'partners.document.downloaded')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries->first()->meta)->toMatchArray(['requirement' => 'licence', 'media' => $this->media->ulid]);
});
