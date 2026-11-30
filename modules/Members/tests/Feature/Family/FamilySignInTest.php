<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Modules\Identity\Models\User;
use Modules\Members\Actions\AddFamilyMember;
use Modules\Members\Data\FamilyInvite;
use Modules\Members\Enums\DependantRelation;
use Modules\Members\Enums\DependantStatus;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Members\Support\MemberAccess;
use Tests\Concerns\SignsInOnDevices;

uses(SignsInOnDevices::class);

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->member = $this->joinedMember('verified', $this->tree['branch'], [
        'member_no' => 'XX-LA-000042',
        'card_no' => 'K7QM2XPA9DRT4WNC',
    ]);
    $this->member->user()->firstOrFail()->forceFill(['name' => 'Amina Okafor'])->save();
    $this->dependant = app(AddFamilyMember::class)->handle($this->member, new FamilyInvite('Tunde Okafor', PhoneNumber::parse('0803 412 7756'), DependantRelation::Spouse));
});

function familyUser(): User
{
    return User::query()->wherePhone(PhoneNumber::parse('0803 412 7756'))->firstOrFail();
}

it('makes the invite active when that phone signs in, with standing Family', function () {
    $this->signInOnDevice();

    $dependant = $this->dependant->refresh();
    expect($dependant->status)->toBe(DependantStatus::Active)
        ->and($dependant->user_id)->toBe(familyUser()->id)
        ->and($dependant->activated_at)->not->toBeNull()
        ->and(MemberAccess::standing(familyUser()))->toBe(MemberStanding::Family)
        ->and(MemberAccess::familyOf(familyUser())?->id)->toBe($this->member->id);
});

it('shows the family state on the Card tab, never the member\'s card', function () {
    $this->signInOnDevice();

    $this->get('/app/card')->assertOk()
        ->assertSee('The member card belongs to Amina, who added you. You can use deals with your own phone.')
        ->assertDontSee('class="mcard"', false)
        ->assertDontSee('XX-LA-000042')
        ->assertDontSee('K7QM')
        ->assertDontSee('Okafor')
        ->assertDontSee('name="offline-card"', false);
    $this->get('/app/card/offline')->assertNotFound();
});

it('refuses the family page to a family member', function () {
    $this->signInOnDevice();

    $this->get('/app/me/family')->assertForbidden();
    $this->post('/app/me/family', ['name' => 'X', 'phone' => '0803 412 7799', 'relation' => 'child'])->assertForbidden();
    $this->post('/app/me/family/'.$this->dependant->ulid.'/remove')->assertForbidden();
    expect(Dependant::query()->count())->toBe(1);
});

it('shows the family badge on Me and none of the member\'s rows', function () {
    $this->signInOnDevice();

    $this->get('/app/me')->assertOk()
        ->assertSee('Family member')
        // A new family user has no name yet: a person icon, not a "?" avatar.
        ->assertSee('class="tile tile-lg"', false)
        ->assertDontSee('class="avatar', false)
        ->assertDontSee('Member card')
        ->assertDontSee('Family members')
        ->assertDontSee('XX-LA-000042')
        ->assertDontSee('Medical and Health Workers Union')
        ->assertDontSee('Amina')
        ->assertSee('Security and devices');
});

it('lets a family member reach Home without their own record, and shows nothing of the member', function () {
    $this->signInOnDevice();

    $this->get('/app')->assertOk()
        ->assertSee('You saved this month')
        ->assertDontSee('Medical and Health Workers Union')
        ->assertDontSee('Amina');
});

it('does not claim the invite for a person with their own confirmed record', function () {
    // The phone joined a union on its own after the invite was sent.
    $user = $this->member(['phone_e164' => '+2348034127756']);
    Member::factory()->create([
        'user_id' => $user->id, 'organisation_id' => $this->tree['other_branch']->id,
        'union_id' => $this->tree['other_union']->id, 'status' => 'verified', 'verified_at' => now(),
    ]);

    $this->signInOnDevice();

    expect($this->dependant->refresh()->status)->toBe(DependantStatus::Invited)
        ->and($this->dependant->user_id)->toBeNull()
        ->and(MemberAccess::standing($user))->toBe(MemberStanding::Verified);
});

it('gives no Family standing while the member is not confirmed', function () {
    $this->signInOnDevice();
    $this->member->forceFill(['status' => 'lapsed'])->save();
    MemberAccess::forget(familyUser());

    expect(MemberAccess::standing(familyUser()))->toBe(MemberStanding::None);
});
