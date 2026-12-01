<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Actions\IssueMemberNumbers;
use Modules\Orgs\Actions\CreateOrganisation;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Enums\OrganisationType;

function issue(Modules\Members\Models\Member $member): Modules\Members\Models\Member
{
    app(IssueMemberNumbers::class)->handle($member);

    return $member->refresh();
}

it('issues {code}-{state}-{6 digits} from the branch state, then the union state, then NG', function () {
    app(UpdateSetting::class)->handle('system', 'brand.code', 'ATU');
    $tree = $this->organisationTree();
    $tree['other_branch']->forceFill(['state' => 'KN'])->save();
    $tree['other_union']->forceFill(['state' => 'OY'])->save();
    $tree['council']->forceFill(['state' => null])->save();
    $tree['union']->forceFill(['state' => null])->save();

    expect(issue($this->joinedMember('verified', $tree['other_branch']))->member_no)->toMatch('/^ATU-KN-\d{6}$/');

    $tree['other_branch']->forceFill(['state' => null])->save();
    expect(issue($this->joinedMember('verified', $tree['other_branch']))->member_no)->toMatch('/^ATU-OY-\d{6}$/')
        ->and(issue($this->joinedMember('verified', $tree['council']))->member_no)->toMatch('/^ATU-NG-\d{6}$/');
});

it('gives numbers that go up', function () {
    $tree = $this->organisationTree();
    $first = (int) substr((string) issue($this->joinedMember('verified', $tree['branch']))->member_no, -6);
    $second = (int) substr((string) issue($this->joinedMember('verified', $tree['branch']))->member_no, -6);

    expect($first)->toBeGreaterThanOrEqual(100001)
        ->and($second)->toBeGreaterThan($first);
});

it('gives a 16-character Crockford card number', function () {
    $member = issue($this->joinedMember('verified', $this->organisationTree()['branch']));

    expect($member->card_no)->toMatch('/^[0-9A-HJKMNP-TV-Z]{16}$/');
});

it('changes nothing when issued again', function () {
    $member = issue($this->joinedMember('verified', $this->organisationTree()['branch']));
    [$no, $card] = [$member->member_no, $member->card_no];

    $member = issue($member);

    expect($member->member_no)->toBe($no)->and($member->card_no)->toBe($card);
});

it('uses a new brand code for new members only', function () {
    app(UpdateSetting::class)->handle('system', 'brand.code', 'ATU');
    $tree = $this->organisationTree();
    $old = issue($this->joinedMember('verified', $tree['branch']));

    app(UpdateSetting::class)->handle('system', 'brand.code', 'NUP');
    $new = issue($this->joinedMember('verified', $tree['branch']));

    expect($old->refresh()->member_no)->toStartWith('ATU-LA-')
        ->and($new->member_no)->toStartWith('NUP-LA-')
        ->and(issue($old)->member_no)->toStartWith('ATU-LA-');
});

it('reads the state of a union with no branches', function () {
    $union = app(CreateOrganisation::class)->handle('system', new OrganisationData(type: OrganisationType::Union, name: 'Lone Union', state: 'EN'));

    expect(issue($this->joinedMember('verified', $union))->member_no)->toMatch('/-EN-\d{6}$/');
});
