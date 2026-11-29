<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Orgs\Actions\AcceptUnionAgreement;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Panels\Union\Pages\AgreementPage;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    // A union fresh from its approved application.
    $this->tree['union']->forceFill([
        'status' => OrganisationStatus::Onboarding,
        'agreement_version' => null,
        'agreement_accepted_at' => null,
        'agreement_accepted_by' => null,
        'agreement_signed_name' => null,
    ])->save();
});

function unionUrl(Organisation $org, string $path = ''): string
{
    return '/union/'.$org->ulid.$path;
}

it('sends an onboarding union from the dashboard to the agreement page', function () {
    $this->asUnionAdmin($this->tree['union'], ['orgs.agreement.accept']);

    $this->get(unionUrl($this->tree['union']))->assertRedirect(unionUrl($this->tree['union'], '/agreement'));
    $this->get(unionUrl($this->tree['union'], '/agreement'))->assertOk()
        ->assertSee('data-help="orgs.union.agreement"', false)
        ->assertSee('Accept the union agreement')
        ->assertSee('The full union agreement is still being written.')
        ->assertSee('draft-1')
        ->assertSee('I accept the union agreement for '.$this->tree['union']->name)
        ->assertSee('Accept and continue');
});

it('still asks for the authenticator app before the agreement', function () {
    $user = $this->orgUser($this->tree['union'], ['orgs.portal.access', 'orgs.dashboard.view', 'orgs.agreement.accept']);
    $user->forceFill(['app_authentication_secret' => null])->save();
    $this->actingAs($user);

    $this->get(unionUrl($this->tree['union'], '/agreement'))->assertRedirect('/union/multi-factor-authentication/set-up');
});

it('shows a Branch admin the waiting text', function () {
    $this->asUnionAdmin($this->tree['branch'], ['orgs.agreement.accept']);

    $this->get(unionUrl($this->tree['branch']))->assertRedirect(unionUrl($this->tree['branch'], '/agreement'));
    $this->get(unionUrl($this->tree['branch'], '/agreement'))->assertOk()
        ->assertSee('An admin of '.$this->tree['union']->name.' needs to accept the agreement first.')
        ->assertDontSee('Accept and continue');
});

it('records the version, time, person and name, makes the union active and audits', function () {
    $user = $this->asUnionAdmin($this->tree['union'], ['orgs.agreement.accept']);

    Livewire::test(AgreementPage::class)
        ->fillForm(['signed_name' => '', 'confirm' => false])
        ->call('accept')
        ->assertHasFormErrors(['signed_name' => 'required', 'confirm' => 'accepted']);

    Livewire::test(AgreementPage::class)
        ->fillForm(['signed_name' => 'Bola Adeyemi', 'confirm' => true])
        ->call('accept')
        ->assertHasNoFormErrors()
        ->assertRedirect(unionUrl($this->tree['union']));

    $union = $this->tree['union']->refresh();
    expect($union->agreement_version)->toBe('draft-1')
        ->and($union->agreement_accepted_at)->not->toBeNull()
        ->and($union->agreement_accepted_by)->toBe($user->id)
        ->and($union->agreement_signed_name)->toBe('Bola Adeyemi')
        ->and($union->status)->toBe(OrganisationStatus::Active);
    $audit = AuditEntry::query()->where('action', 'orgs.agreement.accepted')->sole();
    expect($audit->meta['version'])->toBe('draft-1');

    // Accepting again changes nothing.
    app(AcceptUnionAgreement::class)->handle($user, $union, 'Someone Else');
    expect($union->refresh()->agreement_signed_name)->toBe('Bola Adeyemi')
        ->and(AuditEntry::query()->where('action', 'orgs.agreement.accepted')->count())->toBe(1);
});

it('refuses a person without orgs.agreement.accept at the union', function () {
    $user = $this->asUnionAdmin($this->tree['branch'], ['orgs.agreement.accept']);

    app(AcceptUnionAgreement::class)->handle($user, $this->tree['union'], 'Branch Person');
})->throws(Illuminate\Auth\Access\AuthorizationException::class);

it('opens the dashboard once the agreement is accepted', function () {
    $user = $this->asUnionAdmin($this->tree['union'], ['orgs.agreement.accept']);
    app(AcceptUnionAgreement::class)->handle($user, $this->tree['union'], 'Bola Adeyemi');

    $this->get(unionUrl($this->tree['union']))->assertOk()
        ->assertSee($this->tree['union']->name);
});

it('lets a council under the union follow the union\'s agreement', function () {
    $user = $this->asUnionAdmin($this->tree['council'], ['orgs.agreement.accept']);

    $this->get(unionUrl($this->tree['council']))->assertRedirect(unionUrl($this->tree['council'], '/agreement'));

    $this->tree['union']->forceFill(['agreement_version' => 'draft-1', 'agreement_accepted_at' => now(), 'status' => OrganisationStatus::Active])->save();
    $this->actingAs($user);
    $this->get(unionUrl($this->tree['council']))->assertOk();
});
