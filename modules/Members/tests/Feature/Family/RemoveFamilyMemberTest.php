<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;
use Modules\Members\Actions\AddFamilyMember;
use Modules\Members\Actions\LapseMember;
use Modules\Members\Actions\RejectMember;
use Modules\Members\Actions\SubmitStaffNumber;
use Modules\Members\Data\FamilyInvite;
use Modules\Members\Data\StaffNumberProof;
use Modules\Members\Enums\DependantRelation;
use Modules\Members\Enums\DependantRemoval;
use Modules\Members\Enums\DependantStatus;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\MemberAccess;
use Modules\Messaging\Sms\SmsMessage;
use Tests\Concerns\SignsInOnDevices;

uses(SignsInOnDevices::class);

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->member = $this->joinedMember('verified', $this->tree['branch']);
    $this->memberUser = $this->member->user()->firstOrFail();
    $this->memberUser->forceFill(['name' => 'Amina Okafor'])->save();
    $this->dependant = app(AddFamilyMember::class)->handle($this->member, new FamilyInvite('Tunde Okafor', PhoneNumber::parse('0803 412 7756'), DependantRelation::Spouse));
});

function removalFamilyUser(): User
{
    return User::query()->wherePhone(PhoneNumber::parse('0803 412 7756'))->firstOrFail();
}

it('ends the family member\'s session on their next request and texts them', function () {
    $family = $this->signInOnDevice();
    $this->get('/app/card')->assertOk()->assertSee('The member card belongs to Amina');

    // The member removes them from their own phone.
    $this->newBrowser(self::SAMSUNG_UA);
    $this->asMember($this->memberUser);
    $this->post(route('members.family.remove', $this->dependant->ulid))->assertRedirect(route('members.family'));

    expect($this->dependant->refresh()->status)->toBe(DependantStatus::Removed)
        ->and($this->dependant->removed_reason)->toBe(DependantRemoval::ByMember)
        ->and(Device::query()->where('user_id', removalFamilyUser()->id)->whereNull('signed_out_at')->count())->toBe(0);

    $this->fakeSms()->assertSentTo('+2348034127756', fn (SmsMessage $message): bool => str_contains($message->text, 'Amina removed you as a family member.'));

    // Back on the family member's phone: signed out at once.
    $this->newBrowser(self::ANDROID_UA, $family);
    $this->get('/app/card')->assertRedirect('/sign-in');
    $this->assertGuest();

    $entry = AuditEntry::query()->where('action', 'members.dependant.removed')->sole();
    expect($entry->meta)->toEqual(['reason' => 'by_member'])
        ->and($entry->actor_id)->toBe($this->memberUser->id);
});

it('answers 404 for another member\'s family member', function () {
    $other = $this->joinedMember('verified', $this->tree['other_branch']);
    $this->asMember($other->user()->firstOrFail());

    $this->post(route('members.family.remove', $this->dependant->ulid))->assertNotFound();
    expect($this->dependant->refresh()->status)->toBe(DependantStatus::Invited);
});

it('ends every family member\'s access when the member lapses', function () {
    $this->signInOnDevice();
    $second = app(AddFamilyMember::class)->handle($this->member, new FamilyInvite('Kemi', PhoneNumber::parse('0803 412 7757'), DependantRelation::Child));
    $review = MemberVerification::factory()->create([
        'member_id' => $this->member->id, 'organisation_id' => $this->member->organisation_id,
        'method' => 'recheck', 'result' => 'review', 'reason' => 'recheck_due',
    ]);

    app(LapseMember::class)->handle($review);

    expect($this->dependant->refresh()->status)->toBe(DependantStatus::Removed)
        ->and($this->dependant->removed_reason)->toBe(DependantRemoval::MemberEnded)
        ->and($second->refresh()->status)->toBe(DependantStatus::Removed)
        ->and(Device::query()->where('user_id', removalFamilyUser()->id)->whereNull('signed_out_at')->count())->toBe(0);
    MemberAccess::forget(removalFamilyUser());
    expect(MemberAccess::standing(removalFamilyUser()))->toBe(MemberStanding::None);
});

it('ends every family member\'s access when the member is rejected', function () {
    $this->signInOnDevice();
    $review = MemberVerification::factory()->create([
        'member_id' => $this->member->id, 'organisation_id' => $this->member->organisation_id,
        'method' => 'recheck', 'result' => 'review', 'reason' => 'recheck_due',
    ]);

    app(RejectMember::class)->handle('system', $review, RejectReason::NotMember);

    expect($this->dependant->refresh()->status)->toBe(DependantStatus::Removed)
        ->and($this->dependant->removed_reason)->toBe(DependantRemoval::MemberEnded);
    $entry = AuditEntry::query()->where('action', 'members.dependant.removed')->sole();
    expect($entry->meta)->toEqual(['reason' => 'member_ended'])->and($entry->actor_label)->toBe('system');
});

it('removes a family member who proves their own membership, with joined', function () {
    $this->signInOnDevice();
    $user = removalFamilyUser();

    app(SubmitStaffNumber::class)->handle($user, new StaffNumberProof(
        union: $this->tree['other_union'], branch: $this->tree['other_branch'], staffNumber: '55501', firstName: 'Tunde', surname: 'Okafor',
    ));

    expect($this->dependant->refresh()->status)->toBe(DependantStatus::Removed)
        ->and($this->dependant->removed_reason)->toBe(DependantRemoval::Joined)
        // They keep their session: they are joining, not being sent away.
        ->and(Device::query()->where('user_id', $user->id)->whereNull('signed_out_at')->count())->toBe(1)
        ->and(MemberAccess::standing($user))->toBe(MemberStanding::Pending);
});
