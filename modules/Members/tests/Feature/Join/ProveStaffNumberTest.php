<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Http\Controllers\Join\ConsentController;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\JoinSession;
use Modules\Orgs\Scopes\OrgScope;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->fakeSms();
    $this->person = $this->asMember();
    $this->join = [JoinSession::KEY => ['union' => $this->tree['union']->id, 'branch' => $this->tree['branch']->id]];
});

function staffForm(array $overrides = []): array
{
    return ['first_name' => 'Ada', 'surname' => 'Okafor', 'staff_no' => 'LS-48121', ...$overrides];
}

it('sends a person without a chosen union to the picker', function () {
    $this->get('/app/join/prove')->assertRedirect('/app/join/union');
    $this->post('/app/join/prove', staffForm())->assertRedirect('/app/join/union');
});

it('sends a confirmed member home', function () {
    $member = $this->joinedMember('verified', $this->tree['branch']);
    $this->asMember($member->user()->firstOrFail());

    $this->withSession($this->join)->get('/app/join/prove')->assertRedirect('/app');
});

it('shows the title, step 3 of 3, the union, labels, hints, the trust note and the help key', function () {
    $response = $this->withSession($this->join)->get('/app/join/prove')->assertOk();

    $response->assertSee('<h1 class="h1" tabindex="-1">Confirm you&#039;re a member</h1>', false)
        ->assertSee('Step 3 of 3')
        ->assertSee('Medical and Health Workers Union checks this against its member list.')
        ->assertSee('<label for="first_name">First name</label>', false)
        ->assertSee('<label for="surname">Surname</label>', false)
        ->assertSee('As your employer spells it')
        ->assertSee('<label for="staff_no">Staff or IPPIS number</label>', false)
        ->assertSee('It is on your payslip')
        ->assertSee('autocomplete="given-name"', false)
        ->assertSee('autocomplete="family-name"', false)
        ->assertSee('Only you and your union can see this.')
        ->assertSee('Send to my union')
        ->assertSee('data-help="members.join.prove"', false)
        ->assertSee('href="'.url('/app/join/prove/payslip').'"', false)
        ->assertSee('aria-current="page"', false);

    expect($response->getContent())->toMatch('/<input type="text"[^>]*id="staff_no"[^>]*>/')
        ->and(preg_match('/<input[^>]*id="staff_no"[^>]*>/', (string) $response->getContent(), $m))->toBe(1)
        ->and($m[0])->toContain('autocomplete="off"')->toContain('inputmode="text"');
});

it('shows each empty field in the summary and links its error', function () {
    $this->withSession($this->join)->from('/app/join/prove')
        ->post('/app/join/prove', ['first_name' => '', 'surname' => '', 'staff_no' => ''])
        ->assertRedirect('/app/join/prove');

    $response = $this->get('/app/join/prove')->assertOk();
    $response->assertSee('There is a problem')
        ->assertSee('<a href="#first_name">Enter your first name</a>', false)
        ->assertSee('<a href="#surname">Enter your surname</a>', false)
        ->assertSee('<a href="#staff_no">Enter your staff or IPPIS number</a>', false);

    preg_match('/<input[^>]*id="staff_no"[^>]*>/', (string) $response->getContent(), $m);
    expect($m[0])->toContain('aria-describedby="staff_no-h staff_no-e"')->toContain('aria-invalid="true"');
});

it('confirms a list match and goes to the consent step', function () {
    $this->memberList($this->tree['union'], [['LS48121', 'Okafor']]);

    $response = $this->withSession($this->join)->post('/app/join/prove', staffForm());

    $response->assertRedirect('/app/join/consent');
    $member = Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $this->person->id)->sole();
    $verification = MemberVerification::query()->withoutGlobalScope(OrgScope::class)->sole();
    expect($member->status)->toBe(MemberStatus::Verified)
        ->and($member->meta['first_name'])->toBe('Ada')
        ->and($verification->result)->toBe(VerificationResult::Approved)
        ->and(session(ConsentController::SESSION_KEY))->toBe($verification->id);
});

it('sends a mismatch to the consent step with a review item', function () {
    $this->memberList($this->tree['union'], [['LS48121', 'Bello']]);

    $this->withSession($this->join)->post('/app/join/prove', staffForm())->assertRedirect('/app/join/consent');

    expect(MemberVerification::query()->withoutGlobalScope(OrgScope::class)->sole()->result)->toBe(VerificationResult::Review);
});

it('says when the person has tried too many times today', function () {
    app(UpdateSetting::class)->handle('system', 'members.verification.attempts_per_day', 1);
    $this->withSession($this->join)->post('/app/join/prove', staffForm());

    $this->from('/app/join/prove')->post('/app/join/prove', staffForm(['staff_no' => 'LS-99999']))->assertRedirect('/app/join/prove');

    $this->get('/app/join/prove')->assertOk()
        ->assertSee('You&#039;ve tried a lot of times today. Try again tomorrow, or send a payslip photo.', false);
});

it('sends the person back to the picker when the union stopped taking members', function () {
    $this->tree['union']->forceFill(['agreement_accepted_at' => null])->save();

    $this->withSession($this->join)->post('/app/join/prove', staffForm())->assertRedirect('/app/join/union');
});

it('never shows the staff number again, on an error or a retry', function () {
    $this->withSession($this->join)->from('/app/join/prove')
        ->post('/app/join/prove', staffForm(['first_name' => '']))->assertRedirect('/app/join/prove');
    $html = (string) $this->get('/app/join/prove')->getContent();
    expect($html)->not->toContain('48121')->and($html)->toContain('value="Okafor"');

    // Rejected, then back to try again: the names are filled in, the number is not.
    app(UpdateSetting::class)->handle('system', 'members.matching.not_on_list', 'reject', $this->tree['union']);
    $this->memberList($this->tree['union'], [['LS77777', 'Bello']]);
    $this->post('/app/join/prove', staffForm())->assertRedirect('/app/join/consent');
    expect(Member::query()->withoutGlobalScope(OrgScope::class)->sole()->status)->toBe(MemberStatus::Rejected);

    $html = (string) $this->withSession($this->join)->get('/app/join/prove')->assertOk()->getContent();
    expect($html)->not->toContain('48121')
        ->and($html)->toContain('value="Ada"')
        ->and($html)->toContain('value="Okafor"')
        ->and($html)->toContain('Type it again. We do not show it here.');
});

it('works as a plain form post', function () {
    $this->memberList($this->tree['union'], [['LS48121', 'Okafor']]);
    $html = (string) $this->withSession($this->join)->get('/app/join/prove')->getContent();

    expect($html)->toMatch('#<form method="post" action="'.preg_quote(url('/app/join/prove'), '#').'"[^>]*id="proof"#')
        ->and($html)->toContain('name="_token"')
        ->and($html)->toMatch('/<button type="submit"[^>]*form="proof"/');

    $this->withoutMiddleware(PreventRequestForgery::class)
        ->post('/app/join/prove', staffForm())->assertRedirect('/app/join/consent');
});

it('sends the page no-store', function () {
    expect($this->withSession($this->join)->get('/app/join/prove')->headers->get('Cache-Control'))->toContain('no-store');
});

it('opens the proof pages and takes a proof when the union has several branches', function () {
    // branchesOf() returns several branches; reading a setting at one walks up its parents.
    $second = app(Modules\Orgs\Actions\CreateOrganisation::class)->handle('system', new Modules\Orgs\Data\OrganisationData(
        type: Modules\Orgs\Enums\OrganisationType::Branch, name: 'Yaba Branch', parent: $this->tree['council'], state: 'LA',
    ));
    $second->forceFill(['status' => Modules\Orgs\Enums\OrganisationStatus::Active])->save();
    $this->memberList($this->tree['union'], [['LS-48121', 'Okafor', 'Ada']]);

    $this->withSession($this->join)->get('/app/join/prove')->assertOk();
    $this->get('/app/join/prove/payslip')->assertOk();
    $this->post('/app/join/prove', staffForm())->assertRedirect();

    expect(Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $this->person->id)->value('organisation_id'))
        ->toBe($this->tree['branch']->id);
});
