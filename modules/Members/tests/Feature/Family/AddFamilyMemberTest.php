<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Members\Actions\AddFamilyMember;
use Modules\Members\Actions\RemoveFamilyMember;
use Modules\Members\Data\FamilyInvite;
use Modules\Members\Enums\DependantRelation;
use Modules\Members\Enums\DependantRemoval;
use Modules\Members\Enums\DependantStatus;
use Modules\Members\Exceptions\FamilyRefused;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Messaging\Sms\SmsMessage;

beforeEach(function () {
    $this->tree = $this->organisationTree();
    $this->member = $this->joinedMember('verified', $this->tree['branch']);
    $this->member->user()->firstOrFail()->forceFill(['name' => 'Amina Okafor'])->save();
    config(['app.url' => 'https://members.example.test']);
});

function addFamily(Member $member, string $phone = '0803 412 7756', string $name = 'Tunde Okafor', DependantRelation $relation = DependantRelation::Spouse): Dependant
{
    return app(AddFamilyMember::class)->handle($member, new FamilyInvite($name, PhoneNumber::parse($phone), $relation));
}

function familyRefusal(Closure $fn): ?string
{
    try {
        $fn();
    } catch (FamilyRefused $e) {
        return $e->reason;
    }

    return null;
}

it('adds the family member and texts the number with the member\'s first name and the host, no link path', function () {
    $dependant = addFamily($this->member);

    expect($dependant->status)->toBe(DependantStatus::Invited)
        ->and($dependant->member_id)->toBe($this->member->id)
        ->and($dependant->user_id)->toBeNull()
        ->and($dependant->relation)->toBe(DependantRelation::Spouse)
        ->and($dependant->invited_at)->not->toBeNull();

    $this->fakeSms()->assertSentTo('+2348034127756', function (SmsMessage $message): bool {
        return str_contains($message->text, 'Amina added you as a family member.')
            && str_contains($message->text, 'Sign in at members.example.test with this number')
            && ! str_contains($message->text, 'https://')
            && ! str_contains($message->text, 'members.example.test/')
            && ! str_contains($message->text, 'Okafor');
    });
});

it('stores only the phone hash, never the number', function () {
    $dependant = addFamily($this->member);

    $row = (array) DB::table('dependants')->where('id', $dependant->id)->first();

    expect($row['phone_hash'])->toBe(PhoneNumber::parse('0803 412 7756')->hash())
        ->and(implode('|', array_map(fn ($v) => (string) $v, $row)))->not->toContain('8034127756')
        ->and(array_keys($row))->not->toContain('phone_e164');
});

it('takes the limit from the union setting', function () {
    app(UpdateSetting::class)->handle('system', 'members.family_max', 2, $this->tree['union']);

    addFamily($this->member, '0803 412 7701');
    addFamily($this->member, '0803 412 7702');

    expect(familyRefusal(fn () => addFamily($this->member, '0803 412 7703')))->toBe(FamilyRefused::LIMIT_REACHED)
        ->and(Dependant::query()->count())->toBe(2);
});

it('counts invited and active family members, not removed ones, against the limit', function () {
    app(UpdateSetting::class)->handle('system', 'members.family_max', 1, $this->tree['union']);
    $first = addFamily($this->member, '0803 412 7701');
    app(RemoveFamilyMember::class)->handle($this->member, $first, DependantRemoval::ByMember);

    expect(addFamily($this->member, '0803 412 7702')->status)->toBe(DependantStatus::Invited);
});

it('turns family members off with 0', function () {
    app(UpdateSetting::class)->handle('system', 'members.family_max', 0, $this->tree['union']);

    expect(familyRefusal(fn () => addFamily($this->member)))->toBe(FamilyRefused::FAMILY_OFF);
    $this->fakeSms()->assertNothingSent();
});

it('refuses the member\'s own phone', function () {
    $own = $this->member->user()->firstOrFail()->phone()?->e164();

    expect(familyRefusal(fn () => addFamily($this->member, (string) $own)))->toBe(FamilyRefused::OWN_PHONE);
});

it('refuses the phone of someone with their own member record', function (string $status) {
    $other = $this->joinedMember($status, $this->tree['other_branch']);
    $phone = (string) $other->user()->firstOrFail()->phone()?->e164();

    expect(familyRefusal(fn () => addFamily($this->member, $phone)))->toBe(FamilyRefused::PHONE_IS_MEMBER);
})->with(['pending', 'verified', 'retired', 'lapsed']);

it('accepts the phone of someone whose own record was rejected', function () {
    $other = $this->joinedMember('rejected', $this->tree['other_branch']);
    $phone = (string) $other->user()->firstOrFail()->phone()?->e164();

    expect(addFamily($this->member, $phone)->status)->toBe(DependantStatus::Invited);
});

it('refuses a phone already added by another member, without saying whose', function () {
    $other = $this->joinedMember('verified', $this->tree['other_branch']);
    addFamily($other);

    try {
        addFamily($this->member);
        $this->fail('Expected a refusal.');
    } catch (FamilyRefused $e) {
        expect($e->reason)->toBe(FamilyRefused::PHONE_TAKEN)
            ->and($e->getMessage())->not->toContain((string) $other->user()->firstOrFail()->name);
    }
});

it('reuses the row when a removed family member is added again', function () {
    $first = addFamily($this->member, name: 'Tunde');
    app(RemoveFamilyMember::class)->handle($this->member, $first, DependantRemoval::ByMember);

    $again = addFamily($this->member, name: 'Tunde O.', relation: DependantRelation::Other);

    expect($again->id)->toBe($first->id)
        ->and($again->status)->toBe(DependantStatus::Invited)
        ->and($again->name)->toBe('Tunde O.')
        ->and($again->relation)->toBe(DependantRelation::Other)
        ->and($again->removed_at)->toBeNull()
        ->and($again->removed_reason)->toBeNull()
        ->and(Dependant::query()->count())->toBe(1);
});

it('audits the addition without the name or the phone', function () {
    $dependant = addFamily($this->member);

    $entry = AuditEntry::query()->where('action', 'members.dependant.added')->sole();
    $json = json_encode([$entry->before, $entry->after, $entry->meta]);

    expect($entry->subject_id)->toBe((string) $dependant->id)
        ->and($entry->meta)->toEqual(['relation' => 'spouse'])
        ->and($json)->not->toContain('Tunde')
        ->and($json)->not->toContain('8034127756')
        ->and($json)->not->toContain($dependant->phone_hash);
});

it('stops after members.family_adds_per_day tries in a day, refusals included, with no text', function () {
    app(UpdateSetting::class)->handle('system', 'members.family_adds_per_day', 3);
    $other = $this->joinedMember('verified', $this->tree['other_branch']);
    $otherPhone = (string) $other->user()->firstOrFail()->phone()?->e164();

    // Refused tries count too: a member cannot test many numbers to learn who is a member.
    expect(familyRefusal(fn () => addFamily($this->member, $otherPhone)))->toBe(FamilyRefused::PHONE_IS_MEMBER)
        ->and(familyRefusal(fn () => addFamily($this->member, $otherPhone)))->toBe(FamilyRefused::PHONE_IS_MEMBER);
    $first = addFamily($this->member, '0803 412 7756');
    app(RemoveFamilyMember::class)->handle($this->member, $first, DependantRemoval::ByMember);
    $sms = $this->fakeSms();
    $sent = count($sms->sent());

    expect(familyRefusal(fn () => addFamily($this->member, '0803 412 7756')))->toBe(FamilyRefused::TOO_MANY_ADDS)
        ->and((new FamilyRefused(FamilyRefused::TOO_MANY_ADDS))->field())->toBe('family');
    $sms->assertSentCount($sent);

    $this->travel(1)->days();
    expect(addFamily($this->member, '0803 412 7756')->status)->toBe(DependantStatus::Invited);
});

it('counts tries per member', function () {
    app(UpdateSetting::class)->handle('system', 'members.family_adds_per_day', 1);
    addFamily($this->member, '0803 412 7756');
    $other = $this->joinedMember('verified', $this->tree['other_branch']);

    expect(addFamily($other, '0803 412 7757')->status)->toBe(DependantStatus::Invited)
        ->and(familyRefusal(fn () => addFamily($this->member, '0803 412 7758')))->toBe(FamilyRefused::TOO_MANY_ADDS);
});
