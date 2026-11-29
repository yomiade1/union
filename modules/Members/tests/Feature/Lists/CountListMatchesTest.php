<?php

declare(strict_types=1);

use Modules\Members\Actions\CountListMatches;
use Modules\Members\Support\StaffNumber;

beforeEach(function () {
    $this->tree = $this->organisationTree();
});

it('counts verified and retired members of the same union once per staff number', function () {
    $union = $this->tree['union'];
    $list = $this->memberList($this->tree['council'], [['48121', 'Okafor'], ['48122', 'Bello'], ['48123', 'Adamu'], ['48124', 'Eze']]);

    $this->joinedMember('verified', $this->tree['branch'], ['staff_no_hash' => StaffNumber::hash('48121', $union)]);
    $this->joinedMember('retired', $this->tree['branch'], ['staff_no_hash' => StaffNumber::hash('48122', $union)]);
    // Waiting, rejected and lapsed people do not count.
    $this->joinedMember('pending', $this->tree['branch'], ['staff_no_hash' => StaffNumber::hash('48123', $union)]);
    $this->joinedMember('rejected', $this->tree['branch'], ['staff_no_hash' => StaffNumber::hash('48123', $union)]);
    $this->joinedMember('lapsed', $this->tree['branch'], ['staff_no_hash' => StaffNumber::hash('48124', $union)]);

    $this->assertQueryCountBelow(4, fn () => app(CountListMatches::class)->handle($list));

    expect($list->refresh()->matched)->toBe(2)
        ->and($list->unmatched)->toBe(2);
});

it('does not count a member of another union with the same number', function () {
    $list = $this->memberList($this->tree['union'], [['48121', 'Okafor']]);
    $this->joinedMember('verified', $this->tree['other_branch'], [
        'staff_no_hash' => StaffNumber::hash('48121', $this->tree['other_union']),
    ]);
    // Even a row hashed for the other union's key would not link: the hash key differs per union.
    $this->joinedMember('verified', $this->tree['other_branch'], [
        'staff_no_hash' => StaffNumber::hash('48121', $this->tree['union']),
    ]);

    app(CountListMatches::class)->handle($list);

    expect($list->refresh()->matched)->toBe(0)
        ->and($list->unmatched)->toBe(1);
});
