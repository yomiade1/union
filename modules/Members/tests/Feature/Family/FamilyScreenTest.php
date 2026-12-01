<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Actions\AddFamilyMember;
use Modules\Members\Data\FamilyInvite;
use Modules\Members\Enums\DependantRelation;
use Modules\Members\Enums\DependantStatus;
use Modules\Members\Models\Dependant;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->member = $this->joinedMember('verified', $this->tree['branch']);
    $this->asMember($this->member->user()->firstOrFail());
});

function screenFamily(Tests\TestCase $test, string $phone, string $name, DependantRelation $relation = DependantRelation::Child): Dependant
{
    $member = (fn () => $this->member)->call($test);

    return app(AddFamilyMember::class)->handle($member, new FamilyInvite($name, PhoneNumber::parse($phone), $relation));
}

it('lists live family members with their status', function () {
    $invited = screenFamily($this, '0803 412 7701', 'Kemi Okafor');
    $active = screenFamily($this, '0803 412 7702', 'Tunde Okafor', DependantRelation::Spouse);
    $active->forceFill(['status' => DependantStatus::Active, 'activated_at' => now()])->save();
    $removed = screenFamily($this, '0803 412 7703', 'Gone Person');
    $removed->forceFill(['status' => DependantStatus::Removed, 'removed_at' => now()])->save();

    $this->get('/app/me/family')->assertOk()
        ->assertSee('<h1 class="h1" tabindex="-1">Family members</h1>', false)
        ->assertSee('Add up to 4 people. They can use deals and buy at member prices. They cannot see your wallet or history.')
        ->assertSee('Kemi Okafor')
        ->assertSee('Child · Invited · Not signed in yet')
        ->assertSee('Tunde Okafor')
        ->assertSee('Husband or wife · Can use deals')
        ->assertDontSee('Gone Person')
        ->assertSee('href="'.url('/app/me').'"', false);
});

it('says what family members can and cannot do', function () {
    $this->get('/app/me/family')->assertOk()
        ->assertSee('What family members can and cannot do')
        ->assertSeeInOrder(['Use deals at shops', 'Buy airtime, data and bills at member prices'])
        ->assertSeeInOrder(['See your member card', 'See your wallet or history', 'See your messages or settings'])
        ->assertSee('We text them to say you added them. We never show them your details.');
});

it('shows the add form below the limit', function () {
    $this->get('/app/me/family')->assertOk()
        ->assertSee('action="'.route('members.family.store').'"', false)
        ->assertSee('Their name')
        ->assertSee('Their phone number')
        ->assertSee('type="tel"', false)
        ->assertSee('<span class="pre" aria-hidden="true">+234</span>', false)
        ->assertSee('Like 0803 412 7756')
        ->assertSee('They are your')
        ->assertSee('<select', false)
        ->assertSeeInOrder(['Husband or wife', 'Child', 'Parent', 'Other family'])
        ->assertSee('Add a family member')
        ->assertDontSee('Remove one to add someone else.');
});

it('adds a family member from the form', function () {
    $this->post('/app/me/family', ['name' => 'Kemi Okafor', 'phone' => '0803 412 7701', 'relation' => 'child'])
        ->assertRedirect(route('members.family'));

    expect(Dependant::query()->sole()->name)->toBe('Kemi Okafor');
    $this->fakeSms()->assertSentTo('+2348034127701');
});

it('shows form errors and refusals on the right field', function () {
    $this->post('/app/me/family', ['name' => '', 'phone' => '123', 'relation' => 'cousin'])
        ->assertSessionHasErrors(['name', 'phone', 'relation']);

    $own = (string) $this->member->user()->firstOrFail()->phone()?->e164();
    $this->post('/app/me/family', ['name' => 'Me', 'phone' => $own, 'relation' => 'other'])
        ->assertSessionHasErrors(['phone' => 'You cannot add your own phone number.']);
});

it('shows the limit message at the limit, without the form', function () {
    app(UpdateSetting::class)->handle('system', 'members.family_max', 1, $this->tree['union']);
    screenFamily($this, '0803 412 7701', 'Kemi Okafor');

    $this->get('/app/me/family')->assertOk()
        ->assertSee('You have added 1 family member. Remove one to add someone else.')
        ->assertDontSee('action="'.route('members.family.store').'"', false);
});

it('has a remove form that works without JavaScript and a confirmation sheet', function () {
    $dependant = screenFamily($this, '0803 412 7701', 'Kemi Okafor');

    $this->get('/app/me/family')->assertOk()
        ->assertSee('<form method="post" action="'.route('members.family.remove', $dependant->ulid).'"', false)
        ->assertSee('data-sheet-open="remove-'.$dependant->ulid.'"', false)
        ->assertSee('Remove Kemi Okafor?')
        ->assertSee('They can no longer use member deals. You can add them again later.')
        ->assertSee('Keep');

    $this->post(route('members.family.remove', $dependant->ulid))->assertRedirect(route('members.family'));
    expect($dependant->refresh()->status)->toBe(DependantStatus::Removed);
});

it('shows the family row on Me with the count', function () {
    screenFamily($this, '0803 412 7701', 'Kemi Okafor');

    $this->get('/app/me')->assertOk()
        ->assertSeeInOrder(['Member card', 'Family members', '1 of 4 added'])
        ->assertSee('href="'.route('members.family').'"', false);
});

it('has a help key', function () {
    $this->get('/app/me/family')->assertOk()->assertSee('data-help="members.family"', false);
});

it('runs at most 8 queries', function () {
    screenFamily($this, '0803 412 7701', 'Kemi Okafor');
    screenFamily($this, '0803 412 7702', 'Tunde Okafor');
    // The first request fills the settings and translation caches.
    $this->get('/app/me/family')->assertOk();

    $this->assertQueryCountBelow(8, fn () => $this->get('/app/me/family')->assertOk());
});

it('says to try again tomorrow after too many tries in a day', function () {
    app(UpdateSetting::class)->handle('system', 'members.family_adds_per_day', 1);
    screenFamily($this, '0803 412 7702', 'Bayo Okafor');

    $this->post('/app/me/family', ['name' => 'Kemi Okafor', 'phone' => '0803 412 7701', 'relation' => 'child'])
        ->assertRedirect(route('members.family'));
    $this->get('/app/me/family')->assertOk()->assertSee('There is a problem')
        ->assertSee('<a href="#family">You&#039;ve tried to add a lot of family members today. Try again tomorrow.</a>', false)
        ->assertSee('id="family"', false);
    expect(Dependant::query()->count())->toBe(1);
    $this->fakeSms()->assertSentCount(1);
});
