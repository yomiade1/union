<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\SignPartnerAgreement;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Http\Controllers\Partner\AgreementPdfController;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PartnerRoles;
use Tests\Concerns\PartnerAgreements;

uses(PartnerAgreements::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-07 09:00:00', 'Africa/Lagos'));
    Storage::fake('local');
    Notification::fake();
});

function agreementPageUrl(Partner $partner): string
{
    return '/partner/'.$partner->ulid.'/agreement';
}

function signedWithCopy(Partner $partner, Agreement $agreement): AgreementAcceptance
{
    // The sync queue builds the PDF right after signing.
    return app(SignPartnerAgreement::class)->handle(test()->partnerUser($partner), $partner, $agreement, 'Adebayo Okafor', true, '102.89.4.17', 'Walk browser', 'en')->refresh();
}

it('shows the summary before the full terms, the terms in a details element, the form and the help marker', function () {
    $this->partnerAgreement('1.0', CarbonImmutable::parse('2027-01-01 00:00', 'Africa/Lagos'));
    $partner = $this->agreementPartner();
    $this->asPartnerUser($partner);

    $response = $this->get(agreementPageUrl($partner))->assertOk()
        ->assertSee('Partner agreement')
        ->assertSee('data-help="partners.portal.agreement"', false)
        ->assertSee('Version 1.0 · In force from 1 January 2027')
        ->assertSeeInOrder(['The short version', 'You offer members the deals you publish.', '<details', 'Read the full terms', 'You honour the deals you publish.'], false)
        ->assertSee('Type your full name to sign')
        ->assertSee('autocomplete="name"', false)
        ->assertSee('I agree to the partner agreement for GreenCross Pharmacy')
        ->assertSee('Sign the agreement');

    expect(substr_count((string) $response->getContent(), '<h1'))->toBe(1);
});

it('says the agreement is not ready when none is published, shows no form, and the task does not block', function () {
    $this->partnerAgreement('1.0', published: false);
    $partner = $this->agreementPartner();
    $this->asPartnerUser($partner);

    $this->get(agreementPageUrl($partner))->assertOk()
        ->assertSee("The partner agreement is not ready yet. We'll email you when it is.")
        ->assertDontSee('Sign the agreement');

    $task = Checklist::for($partner)->find('agreement');
    expect($task?->url)->toBeNull()
        ->and($task?->blocksNow())->toBeFalse();
});

it('blocks Send for review while the agreement is published and not signed (the agreement task has a handler)', function () {
    $this->partnerAgreement();
    $partner = $this->agreementPartner();

    $task = Checklist::for($partner)->find('agreement');
    expect($task?->url)->toBe('http://localhost/partner/'.$partner->ulid.'/agreement')
        ->and($task?->blocksNow())->toBeTrue()
        ->and(collect(Checklist::for($partner)->blockingLeft())->pluck('key'))->toContain('agreement');
});

it('shows an upcoming version with what changed and its own form', function () {
    $current = $this->partnerAgreement('1.0', CarbonImmutable::parse('2027-01-01 00:00', 'Africa/Lagos'));
    $partner = $this->agreementPartner();
    signedWithCopy($partner, $current);
    $this->partnerAgreement('2.0', CarbonImmutable::parse('2027-02-15 00:00', 'Africa/Lagos'), changes: ['en' => 'Fees: none for the first 3 months.']);
    $this->asPartnerUser($partner);

    $this->get(agreementPageUrl($partner))->assertOk()
        ->assertSee('Signed by Adebayo Okafor on 7 January 2027.')
        ->assertSee('A new version starts on 15 February 2027.')
        ->assertSee('What changed')
        ->assertSee('Fees: none for the first 3 months.')
        ->assertSee('Sign version 2.0')
        ->assertSee('Sign the agreement');
});

it('shows the signed copy link only to people who manage the business or sign', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();
    signedWithCopy($partner, $agreement);

    $this->asPartnerUser($partner, PartnerRoles::MANAGER);
    $this->get(agreementPageUrl($partner))->assertOk()->assertSee('Download your signed copy (PDF)');

    $this->app['auth']->forgetGuards();
    $this->asPartnerUser($partner, PartnerRoles::CASHIER);
    $this->get(agreementPageUrl($partner))->assertOk()
        ->assertSee('Signed by Adebayo Okafor')
        ->assertDontSee('Download your signed copy (PDF)');
});

it('downloads the signed copy through a signed link, as an attachment, and audits it', function () {
    $agreement = $this->partnerAgreement('1.2');
    $partner = $this->agreementPartner();
    $acceptance = signedWithCopy($partner, $agreement);
    $this->asPartnerUser($partner);

    $this->get(route('filament.partner.partners.agreements.pdf', ['tenant' => $partner->ulid, 'acceptance' => $acceptance->ulid]))->assertForbidden();

    $response = $this->get(AgreementPdfController::url($partner, $acceptance))->assertOk();
    expect($response->headers->get('Content-Disposition'))->toBe('attachment; filename=partner-agreement-1.2.pdf')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(substr((string) $response->streamedContent(), 0, 5))->toBe('%PDF-');

    expect(AuditEntry::query()->where('action', 'partners.agreement.downloaded')->sole()->meta)
        ->toEqual(['partner' => $partner->ulid, 'agreement' => $agreement->ulid, 'version' => '1.2']);
});

it('refuses another partner\'s copy and a role without the right with 404', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();
    $other = $this->agreementPartner(['trading_name' => 'Other Stores']);
    $acceptance = signedWithCopy($partner, $agreement);

    $this->asPartnerUser($other);
    $url = URL::temporarySignedRoute('filament.partner.partners.agreements.pdf', now()->addMinutes(5), ['tenant' => $other->ulid, 'acceptance' => $acceptance->ulid]);
    $this->get($url)->assertNotFound();

    $this->app['auth']->forgetGuards();
    $this->asPartnerUser($partner, PartnerRoles::CASHIER);
    $this->get(AgreementPdfController::url($partner, $acceptance))->assertNotFound();
});

it('lets staff with partners.partners.view download a copy, and nobody else', function () {
    $agreement = $this->partnerAgreement('1.2');
    $partner = $this->agreementPartner();
    $acceptance = signedWithCopy($partner, $agreement);
    $url = Modules\Partners\Http\Controllers\Admin\AgreementPdfController::url($acceptance);

    $this->asStaff(['partners.checks.view']);
    $this->get($url)->assertNotFound();

    $this->app['auth']->forgetGuards();
    $this->asStaff(['partners.partners.view']);
    $response = $this->get($url)->assertOk();
    expect($response->headers->get('Content-Disposition'))->toBe('attachment; filename=partner-agreement-1.2.pdf');

    $this->get(route('filament.admin.partners.agreements.staff_pdf', ['acceptance' => $acceptance->ulid]))->assertForbidden();
});

it('offers the first version before it starts, without calling it new', function () {
    $this->partnerAgreement('1.0', CarbonImmutable::parse('2027-01-10 00:00', 'Africa/Lagos'));
    $partner = $this->agreementPartner();
    $this->asPartnerUser($partner);

    $this->get(agreementPageUrl($partner))->assertOk()
        ->assertSee('The partner agreement starts on 10 January 2027. You can sign it now.')
        ->assertDontSee('A new version starts')
        ->assertSee('Sign version 1.0');
});
