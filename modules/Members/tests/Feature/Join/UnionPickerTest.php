<?php

declare(strict_types=1);

use Modules\Members\Support\JoinSession;
use Modules\Orgs\Actions\CreateOrganisation;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;

/**
 * @param  array<string, mixed>  $attributes
 */
function pickerOrg(OrganisationType $type, string $name, ?Organisation $parent = null, array $attributes = []): Organisation
{
    $org = app(CreateOrganisation::class)->handle('system', new OrganisationData(type: $type, name: $name, parent: $parent, state: 'LA'));
    $org->forceFill([
        'status' => OrganisationStatus::Active,
        ...($type === OrganisationType::Union ? ['agreement_version' => 'draft-1', 'agreement_accepted_at' => now()] : []),
        ...$attributes,
    ])->save();

    return $org;
}

/**
 * @return array{union: Organisation, ikeja: Organisation, agege: Organisation, lone: Organisation, other_branch: Organisation}
 */
function pickerTree(): array
{
    $union = pickerOrg(OrganisationType::Union, 'Allied Teachers Union');
    $ikeja = pickerOrg(OrganisationType::Branch, 'Ikeja Branch', $union);
    $agege = pickerOrg(OrganisationType::Branch, 'Agege Branch', $union);
    $lone = pickerOrg(OrganisationType::Union, 'Lone Teachers Guild');
    $other = pickerOrg(OrganisationType::Union, 'Medical Workers Union');
    $otherBranch = pickerOrg(OrganisationType::Branch, 'Badagry Branch', $other);

    return ['union' => $union, 'ikeja' => $ikeja, 'agege' => $agege, 'lone' => $lone, 'other_branch' => $otherBranch];
}

it('needs a signed-in member', function () {
    $this->get('/app/join/union')->assertRedirect('/sign-in');
    $this->post('/app/join/union', ['union' => 'x'])->assertRedirect('/sign-in');
    $this->post('/app/join/branch')->assertRedirect('/sign-in');
});

it('shows the title, step 2 of 3, the search label and the help key', function () {
    $this->asMember();

    $this->get('/app/join/union')->assertOk()
        ->assertSee('<h1 class="h1" tabindex="-1">Which union are you in?</h1>', false)
        ->assertSee('Step 2 of 3')
        ->assertSee('<label for="q" class="label">Search for your union</label>', false)
        ->assertSee('type="search"', false)
        ->assertSee('data-help="members.join.union"', false)
        ->assertSee('My union is not here')
        ->assertSee('Tell us and we&#039;ll get in touch with them', false);

    expect($this->get('/app/join/union')->getContent())->toMatch('/<button type="submit"[^>]*>\s*Find\s*<\/button>/');
});

it('lists matching unions as radios with their meta', function () {
    $tree = pickerTree();
    $this->asMember();

    $this->get('/app/join/union?q=teach')->assertOk()
        ->assertSee('<legend class="sr">Unions that match</legend>', false)
        ->assertSee('name="union" value="'.$tree['union']->ulid.'"', false)
        ->assertSee('name="union" value="'.$tree['lone']->ulid.'"', false)
        ->assertDontSee('Medical Workers Union')
        ->assertSee('Lagos · 2 branches')
        ->assertSee('Lagos · 0 branches')
        ->assertSee('This is my union')
        ->assertSee('action="'.route('members.join.union.choose').'"', false);
});

it('shows the empty state with the query escaped when nothing matches', function () {
    pickerTree();
    $this->asMember();

    $this->get('/app/join/union?q='.urlencode('<b>Zzqx</b>'))->assertOk()
        ->assertSee('We cannot find a union called “&lt;b&gt;Zzqx&lt;/b&gt;”. Check the spelling, or tell us about it below.', false)
        ->assertDontSee('<b>Zzqx</b>', false)
        ->assertDontSee('This is my union');
});

it('stores the chosen union in the session and shows the branch select', function () {
    $tree = pickerTree();
    $this->asMember();

    $this->post('/app/join/union', ['union' => $tree['union']->ulid, 'q' => 'teach'])
        ->assertRedirect(route('members.join.union'))
        ->assertSessionHas(JoinSession::KEY, ['union' => $tree['union']->id, 'branch' => null]);

    $this->get('/app/join/union')->assertOk()
        ->assertSee('Allied Teachers Union')
        ->assertSee('checked', false)
        ->assertSee('Change union')
        ->assertSee('href="'.route('members.join.union', ['change' => 1]).'"', false)
        ->assertSee('<label for="branch">Your branch</label>', false)
        ->assertSeeInOrder(['Agege Branch', 'Ikeja Branch'])
        ->assertDontSee('Badagry Branch')
        ->assertSee('form="branch-form"', false)
        ->assertDontSee('My union is not here');
});

it('gives a field error for a union that is not eligible', function (string $which) {
    $tree = pickerTree();
    $suspended = pickerOrg(OrganisationType::Union, 'Suspended Teachers Union', attributes: ['status' => OrganisationStatus::Suspended]);
    $value = match ($which) {
        'suspended' => $suspended->ulid,
        'branch' => $tree['ikeja']->ulid,
        'unknown' => '01JZZZZZZZZZZZZZZZZZZZZZZZ',
        'empty' => '',
    };
    $this->asMember();

    $this->from('/app/join/union?q=teach')->post('/app/join/union', ['union' => $value, 'q' => 'teach'])
        ->assertRedirect(route('members.join.union', ['q' => 'teach']))
        ->assertSessionHasErrors(['union' => 'Choose your union from the list'])
        ->assertSessionMissing(JoinSession::KEY);
})->with(['suspended', 'branch', 'unknown', 'empty']);

it('refuses a branch of another union', function () {
    $tree = pickerTree();
    $this->asMember();
    $this->post('/app/join/union', ['union' => $tree['union']->ulid]);

    $this->post('/app/join/branch', ['branch' => $tree['other_branch']->ulid])
        ->assertRedirect(route('members.join.union'))
        ->assertSessionHasErrors(['branch' => 'Choose your branch']);

    expect(session(JoinSession::KEY))->toBe(['union' => $tree['union']->id, 'branch' => null]);
});

it('asks for a branch when the union has branches', function () {
    $tree = pickerTree();
    $this->asMember();
    $this->post('/app/join/union', ['union' => $tree['union']->ulid]);

    $this->post('/app/join/branch', [])->assertRedirect(route('members.join.union'));

    $this->get('/app/join/union')->assertOk()
        ->assertSee('There is a problem')
        ->assertSee('<a href="#branch">Choose your branch</a>', false)
        ->assertSee('<p class="err" id="branch-e">', false)
        ->assertSee('aria-invalid="true"', false);
});

it('stores the branch and continues to the proof step', function () {
    $tree = pickerTree();
    $this->asMember();
    $this->post('/app/join/union', ['union' => $tree['union']->ulid]);

    $this->post('/app/join/branch', ['branch' => $tree['ikeja']->ulid])
        ->assertRedirect('/app/join/prove')
        ->assertSessionHas(JoinSession::KEY, ['union' => $tree['union']->id, 'branch' => $tree['ikeja']->id]);
});

it('continues with no branch for a union without branches', function () {
    $tree = pickerTree();
    $this->asMember();
    $this->post('/app/join/union', ['union' => $tree['lone']->ulid]);

    $this->get('/app/join/union')->assertOk()->assertDontSee('Your branch')->assertSee('form="branch-form"', false);

    $this->post('/app/join/branch', [])
        ->assertRedirect('/app/join/prove')
        ->assertSessionHas(JoinSession::KEY, ['union' => $tree['lone']->id, 'branch' => null]);
});

it('sends the branch step back to the search when no union is chosen', function () {
    pickerTree();
    $this->asMember();

    $this->post('/app/join/branch', [])->assertRedirect(route('members.join.union'));
});

it('clears the choice with change union', function () {
    $tree = pickerTree();
    $this->asMember();
    $this->post('/app/join/union', ['union' => $tree['union']->ulid]);
    $this->post('/app/join/branch', ['branch' => $tree['ikeja']->ulid]);

    $this->get('/app/join/union?change=1')->assertRedirect(route('members.join.union'))
        ->assertSessionMissing(JoinSession::KEY);
    $this->get('/app/join/union')->assertDontSee('Change union')->assertSee('My union is not here');
});

it('forgets a chosen union that is no longer eligible', function () {
    $tree = pickerTree();
    $this->asMember();
    $this->post('/app/join/union', ['union' => $tree['union']->ulid]);
    $tree['union']->forceFill(['status' => OrganisationStatus::Suspended])->save();

    $this->get('/app/join/union')->assertOk()->assertDontSee('Change union');
    expect(session(JoinSession::KEY))->toBeNull();
});

it('works as plain form posts without JavaScript', function () {
    pickerTree();
    $this->asMember();

    $html = $this->get('/app/join/union?q=teach')->assertOk()->getContent();

    expect($html)->toContain('<form method="get" action="'.route('members.join.union').'"')
        ->toContain('<form method="post" action="'.route('members.join.union.choose').'"')
        ->toContain('<form method="post" action="'.route('members.join.union_missing').'"')
        ->not->toContain('wire:model')
        ->not->toContain('wire:click');
});

it('sends member pages no-store', function () {
    $this->asMember();

    expect($this->get('/app/join/union')->headers->get('Cache-Control'))->toContain('no-store');
});

it('sends a person who is pending or confirmed to the app', function (string $status) {
    $tree = pickerTree();
    $this->asJoinedMember($status, $tree['ikeja']);

    $this->get('/app/join/union')->assertRedirect(route('members.home'));
    $this->post('/app/join/union', ['union' => $tree['union']->ulid])->assertRedirect(route('members.home'));
    $this->post('/app/join/branch', [])->assertRedirect(route('members.home'));
    expect(session(JoinSession::KEY))->toBeNull();
})->with(['pending', 'verified']);

it('lets a person who was rejected or lapsed choose again', function (string $status) {
    $tree = pickerTree();
    $this->asJoinedMember($status, $tree['ikeja']);

    $this->get('/app/join/union')->assertOk()->assertSee('Which union are you in?');
})->with(['rejected', 'lapsed']);
