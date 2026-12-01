<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Partners\Actions\SetRequirementStatus;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\UploadPartnerDocument;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Support\PartnerRoles;

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Africa/Lagos'));
    test()->requirementSet([
        ['key' => 'menu', 'type' => 'document', 'group' => 'proof', 'label' => ['en' => 'Price list'], 'rules' => ['formats' => ['pdf'], 'max_mb' => 2]],
        ['key' => 'insurance', 'type' => 'document', 'group' => 'proof', 'expires' => true, 'label' => ['en' => 'Insurance certificate'], 'rules' => ['formats' => ['pdf'], 'max_mb' => 2]],
    ]);
});

function documentsPartner(): Partner
{
    $partner = test()->partner(['type' => 'regulated']);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner;
}

function documentsRow(Partner $partner, string $key): PartnerRequirement
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', $key)->sole();
}

function documentsUpload(Partner $partner, string $key, ?int $daysLeft = null): void
{
    app(UploadPartnerDocument::class)->handle(
        test()->partnerUser($partner),
        documentsRow($partner, $key),
        test()->documentUpload('pdf'),
        $daysLeft === null ? null : CarbonImmutable::today('Africa/Lagos')->addDays($daysLeft),
    );
}

function documentsUrl(Partner $partner): string
{
    return '/partner/'.$partner->ulid.'/documents';
}

it('lists uploaded documents with their status, dates and expiry badges', function () {
    $partner = documentsPartner();
    documentsUpload($partner, 'menu');
    documentsUpload($partner, 'insurance', 20);
    documentsUpload($partner, 'licence', 200);
    $this->asPartnerUser($partner);

    $this->get(documentsUrl($partner))->assertOk()
        ->assertSee('Documents')
        ->assertSee('Price list')
        ->assertSee('Insurance certificate')
        ->assertSee('Business licence')
        ->assertSee('Sent')
        ->assertSee('1 Feb 2027')
        ->assertSee('21 Feb 2027')
        ->assertSee('Expires in 20 days')
        ->assertDontSee('Expires in 200 days')
        ->assertSee('Upload a new one')
        ->assertSee('data-help="partners.portal.documents"', false);
});

it('shows an expired document as expired, and on the checklist as not done', function () {
    $partner = documentsPartner();
    documentsUpload($partner, 'insurance', 2);
    $this->travel(3)->days();
    app(SetRequirementStatus::class)->handle(documentsRow($partner, 'insurance'), RequirementStatus::Expired, null, 'This document expired.');
    $this->asPartnerUser($partner);

    $this->get(documentsUrl($partner))->assertOk()->assertSee('Expired');
    $this->get('/partner/'.$partner->ulid)->assertOk()
        ->assertSee('Expired on 3 Feb 2027');
});

it('links each file through a short signed download link', function () {
    $partner = documentsPartner();
    documentsUpload($partner, 'menu');
    $this->asPartnerUser($partner);
    $row = documentsRow($partner, 'menu');

    $html = (string) $this->get(documentsUrl($partner))->assertOk()->getContent();

    expect($html)->toMatch('#/partner/'.$partner->ulid.'/documents/'.$row->ulid.'\?expires=\d+&amp;signature=[0-9a-f]{64}#')
        ->toContain('/partner/'.$partner->ulid.'/tasks/menu');
});

it('shows the empty state when nothing is uploaded', function () {
    $partner = documentsPartner();
    $this->asPartnerUser($partner);

    $this->get(documentsUrl($partner))->assertOk()
        ->assertSee('You have not uploaded any documents yet.');
});

it('refuses a Cashier', function () {
    $partner = documentsPartner();
    $this->asPartnerUser($partner, PartnerRoles::CASHIER);

    $this->get(documentsUrl($partner))->assertForbidden();
});

it('never shows another partner\'s documents', function () {
    $other = documentsPartner();
    documentsUpload($other, 'insurance', 20);
    $partner = documentsPartner();
    documentsUpload($partner, 'menu');
    $this->asPartnerUser($partner);

    $this->get(documentsUrl($partner))->assertOk()
        ->assertSee('Price list')
        ->assertDontSee('Insurance certificate')
        ->assertDontSee(documentsRow($other, 'insurance')->ulid);
});

it('keeps the query count bounded', function () {
    $partner = documentsPartner();
    documentsUpload($partner, 'menu');
    documentsUpload($partner, 'insurance', 20);
    documentsUpload($partner, 'licence', 200);
    $this->asPartnerUser($partner);
    $this->get(documentsUrl($partner))->assertOk();

    $this->assertQueryCountBelow(10, fn () => $this->get(documentsUrl($partner))->assertOk());
});
