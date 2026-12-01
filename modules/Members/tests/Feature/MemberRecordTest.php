<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Models\Member;
use Modules\Members\Support\StaffNumber;

it('keeps one member row per user', function () {
    $tree = $this->organisationTree();
    $member = $this->joinedMember('pending', $tree['branch']);

    expect(fn () => Member::factory()->create(['user_id' => $member->user_id, 'organisation_id' => $tree['branch']->id, 'union_id' => $tree['union']->id]))
        ->toThrow(QueryException::class);
});

it('fills the union from the organisation and starts pending', function () {
    $tree = $this->organisationTree();
    $member = $this->joinedMember('pending', $tree['branch']);

    expect($member->union_id)->toBe($tree['union']->id)
        ->and($member->organisation_id)->toBe($tree['branch']->id)
        ->and($member->status)->toBe(MemberStatus::Pending)
        ->and($member->union?->is($tree['union']))->toBeTrue()
        ->and($member->organisation?->is($tree['branch']))->toBeTrue()
        ->and($member->user?->is($member->user()->first()))->toBeTrue()
        ->and($member->getRouteKeyName())->toBe('ulid')
        ->and($member->ulid)->toHaveLength(26);
});

it('refuses an unknown status or method in the database', function (string $column) {
    $member = $this->joinedMember('pending', $this->organisationTree()['branch']);

    expect(fn () => DB::table('members')->where('id', $member->id)->update([$column => 'invented']))
        ->toThrow(QueryException::class);
})->with(['status', 'verified_method']);

it('refuses two confirmed members of one union with the same staff number', function () {
    $tree = $this->organisationTree();
    $hash = StaffNumber::hash('480021', $tree['union']);
    $this->joinedMember('verified', $tree['branch'], ['staff_no' => '480021', 'staff_no_hash' => $hash]);

    // A pending or rejected person may type a number already in use.
    $pending = $this->joinedMember('pending', $tree['branch'], ['staff_no' => '480021', 'staff_no_hash' => $hash]);
    expect($pending->exists)->toBeTrue();

    expect(fn () => $this->joinedMember('retired', $tree['council'], ['staff_no' => '480021', 'staff_no_hash' => $hash]))
        ->toThrow(QueryException::class);
});

it('allows the same staff number in two unions', function () {
    $tree = $this->organisationTree();
    $this->joinedMember('verified', $tree['branch'], ['staff_no' => '480021', 'staff_no_hash' => StaffNumber::hash('480021', $tree['union'])]);
    $other = $this->joinedMember('verified', $tree['other_branch'], ['staff_no' => '480021', 'staff_no_hash' => StaffNumber::hash('480021', $tree['other_union'])]);

    expect($other->exists)->toBeTrue();
});

it('stores the staff number encrypted', function () {
    $member = $this->joinedMember('pending', $this->organisationTree()['branch'], ['staff_no' => '480021']);

    $raw = DB::table('members')->where('id', $member->id)->value('staff_no');

    expect($raw)->toBeString()->not->toContain('480021')
        ->and($member->fresh()?->staff_no)->toBe('480021');
});

it('counts as confirmed when verified, or retired while retired access is on', function () {
    $tree = $this->organisationTree();

    expect($this->joinedMember('verified', $tree['branch'])->isConfirmed())->toBeTrue()
        ->and($this->joinedMember('pending', $tree['branch'])->isConfirmed())->toBeFalse()
        ->and($this->joinedMember('lapsed', $tree['branch'])->isConfirmed())->toBeFalse()
        ->and($this->joinedMember('retired', $tree['branch'])->isConfirmed())->toBeTrue();
});
