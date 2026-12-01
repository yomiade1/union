<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\SignPartnerAgreement;
use Modules\Partners\Agreements\AgreementText;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Jobs\BuildAgreementPdf;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PartnerRoles;
use Tests\Concerns\PartnerAgreements;

uses(PartnerAgreements::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-07 09:00:00', 'Africa/Lagos'));
    Queue::fake([BuildAgreementPdf::class]);
    Notification::fake();
});

function signAgreement(User $actor, Partner $partner, Agreement $agreement, string $name = 'Adebayo Okafor', bool $agreed = true): AgreementAcceptance
{
    return app(SignPartnerAgreement::class)->handle($actor, $partner, $agreement, $name, $agreed, '102.89.4.17', 'Mozilla/5.0 (Linux; Android 14) Test', 'en');
}

it('records the signature with version, time, address, browser, user, name, locale and summary hash, and passes the task', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();
    $owner = $this->partnerUser($partner);
    expect($this->agreementRow($partner)->status)->toBe(RequirementStatus::Missing);

    $acceptance = signAgreement($owner, $partner, $agreement, '  Adebayo Okafor ');

    expect($acceptance->agreement_id)->toBe($agreement->id)
        ->and($acceptance->acceptor_type)->toBe($partner->getMorphClass())
        ->and($acceptance->acceptor_id)->toBe($partner->id)
        ->and($acceptance->user_id)->toBe($owner->id)
        ->and($acceptance->signed_name)->toBe('Adebayo Okafor')
        ->and($acceptance->locale)->toBe('en')
        ->and($acceptance->ip)->toBe('102.89.4.17')
        ->and($acceptance->ua)->toBe('Mozilla/5.0 (Linux; Android 14) Test')
        ->and($acceptance->summary_hash)->toBe(hash('sha256', AgreementText::summaryFor($agreement, 'en')))
        ->and($acceptance->created_at?->toIso8601String())->toBe(CarbonImmutable::now()->toIso8601String())
        ->and($this->agreementRow($partner)->status)->toBe(RequirementStatus::Passed);

    Queue::assertPushed(BuildAgreementPdf::class, fn (BuildAgreementPdf $job): bool => $job->acceptanceId === $acceptance->id);
});

it('cuts a long browser string to 255 characters', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();

    $acceptance = app(SignPartnerAgreement::class)->handle($this->partnerUser($partner), $partner, $agreement, 'Adebayo Okafor', true, '102.89.4.17', str_repeat('a', 400), 'en');

    expect(strlen((string) $acceptance->ua))->toBe(255);
});

it('returns the first signature when the partner signs again', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();
    $owner = $this->partnerUser($partner);

    $first = signAgreement($owner, $partner, $agreement);
    $second = signAgreement($this->partnerUser($partner), $partner, $agreement, 'Someone Else');

    expect($second->id)->toBe($first->id)
        ->and($second->signed_name)->toBe('Adebayo Okafor')
        ->and(AgreementAcceptance::query()->count())->toBe(1);
    Queue::assertPushed(BuildAgreementPdf::class, 1);
});

it('refuses a box not ticked and a name too short', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();
    $owner = $this->partnerUser($partner);

    expect(fn () => signAgreement($owner, $partner, $agreement, agreed: false))
        ->toThrow(fn (ValidationException $e) => expect($e->errors()['agreed'][0])->toBe('Tick the box to agree to the partner agreement'))
        ->and(fn () => signAgreement($owner, $partner, $agreement, name: ' A '))
        ->toThrow(fn (ValidationException $e) => expect($e->errors()['signed_name'][0])->toBe('Type your full name (2 to 150 characters)'))
        ->and(AgreementAcceptance::query()->count())->toBe(0);
});

it('refuses a draft, a replaced version and another type of agreement', function () {
    $partner = $this->agreementPartner();
    $owner = $this->partnerUser($partner);
    $old = $this->partnerAgreement('1.0', CarbonImmutable::now()->subMonth());
    $this->partnerAgreement('1.1', CarbonImmutable::now()->subDay());
    $draft = $this->partnerAgreement('2.0', CarbonImmutable::now()->addMonth(), published: false);
    $union = $this->partnerAgreement('9.0', type: 'union');

    foreach ([$old, $draft, $union] as $agreement) {
        expect(fn () => signAgreement($owner, $partner, $agreement))
            ->toThrow(fn (ValidationException $e) => expect($e->errors()['agreement'][0])->toBe('This version of the agreement cannot be signed.'));
    }
});

it('lets a Business manager see that only an owner can sign, and the action refuses them', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();
    $manager = $this->asPartnerUser($partner, PartnerRoles::MANAGER);

    $this->get('/partner/'.$partner->ulid.'/agreement')->assertOk()
        ->assertSee('Only an owner of GreenCross Pharmacy can sign.')
        ->assertDontSee('Sign the agreement');

    expect(fn () => signAgreement($manager, $partner, $agreement))->toThrow(AuthorizationException::class);
    $this->post('/partner/'.$partner->ulid.'/agreement/sign', ['agreement' => $agreement->ulid, 'signed_name' => 'Ada Manager', 'agreed' => '1'])
        ->assertForbidden();
    expect(AgreementAcceptance::query()->count())->toBe(0);
});

it('refuses a staff user holding every platform permission (PTR-13)', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();
    $staff = $this->staff(['core.admin.access', 'partners.partners.manage', 'partners.agreements.manage', 'partners.agreements.sign', 'partners.business.manage', 'partners.portal.access', 'partners.requirements.waive']);

    expect(fn () => signAgreement($staff, $partner, $agreement))->toThrow(AuthorizationException::class)
        ->and(AgreementAcceptance::query()->count())->toBe(0);
});

it('signs through the page form and shows the signature', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();
    $owner = $this->asPartnerUser($partner);

    $this->post('/partner/'.$partner->ulid.'/agreement/sign', ['agreement' => $agreement->ulid, 'signed_name' => 'Adebayo Okafor', 'agreed' => '1'], ['User-Agent' => 'Walk browser'])
        ->assertRedirect('/partner/'.$partner->ulid.'/agreement');

    $acceptance = AgreementAcceptance::query()->sole();
    expect($acceptance->user_id)->toBe($owner->id)
        ->and($acceptance->ua)->toBe('Walk browser')
        ->and($acceptance->ip)->toBe('127.0.0.1');

    $this->get('/partner/'.$partner->ulid.'/agreement')->assertOk()
        ->assertSee('Signed by Adebayo Okafor on 7 January 2027.');
});

it('sends errors back to the form when the box is not ticked', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();
    $this->asPartnerUser($partner);

    $this->followingRedirects()
        ->from('/partner/'.$partner->ulid.'/agreement')
        ->post('/partner/'.$partner->ulid.'/agreement/sign', ['agreement' => $agreement->ulid, 'signed_name' => 'Adebayo Okafor'])
        ->assertOk()
        ->assertSee('Tick the box to agree to the partner agreement')
        ->assertSee('value="Adebayo Okafor"', false);
    expect(AgreementAcceptance::query()->count())->toBe(0);
});

it('audits the signature without the name, address or browser', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();

    signAgreement($this->partnerUser($partner), $partner, $agreement);

    $entry = AuditEntry::query()->where('action', 'partners.agreement.signed')->sole();
    expect($entry->meta)->toEqual(['partner' => $partner->ulid, 'agreement' => $agreement->ulid, 'version' => '1.0']);
    $stored = json_encode([$entry->before, $entry->after, $entry->meta]);
    expect($stored)->not->toContain('Adebayo')
        ->and($stored)->not->toContain('102.89')
        ->and($stored)->not->toContain('Mozilla');
});

it('blocks Send for review while the agreement task is undone, with the real task pages', function () {
    $agreement = $this->partnerAgreement();
    $partner = $this->agreementPartner();
    $owner = $this->partnerUser($partner);
    Modules\Partners\Models\PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', '!=', 'agreement')
        ->update(['status' => RequirementStatus::Passed->value]);

    expect(fn () => app(Modules\Partners\Actions\SubmitPartnerForReview::class)->handle($owner, $partner))->toThrow(ValidationException::class);

    signAgreement($owner, $partner, $agreement);
    app(Modules\Partners\Actions\SubmitPartnerForReview::class)->handle($owner, $partner->refresh());

    expect($partner->refresh()->status->value)->toBe('submitted');
});

it('has a task handler for every requirement type', function () {
    $handlers = app(Modules\Partners\Checklist\TaskHandlers::class);

    foreach (Modules\Partners\Enums\RequirementType::cases() as $type) {
        expect($handlers->for($type))->not->toBeNull($type->value.' has no task handler');
    }
});
