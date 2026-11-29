<?php

declare(strict_types=1);

use Modules\Members\Enums\MatchOutcome;
use Modules\Members\Enums\MatchReason;
use Modules\Members\Matching\MatchInput;
use Modules\Members\Matching\MatchRules;
use Modules\Members\Matching\MatchSource;
use Modules\Members\Matching\MemberMatcher;
use Modules\Members\Models\MemberListRow;
use Modules\Members\Support\PersonName;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;

/*
 * The matcher with in-memory rows: no database. The tree is union 1 > council 2 > branch 3.
 */

function matcherOrg(int $id, string $path, OrganisationType $type, string $name, ?string $short = null): Organisation
{
    $org = new Organisation;
    $org->forceFill(['id' => $id, 'path' => $path, 'type' => $type, 'name' => $name, 'short_name' => $short]);

    return $org;
}

function matcherRow(int $orgId, string $surname, ?string $first = null, ?string $branch = null, bool $retired = false): MemberListRow
{
    $row = new MemberListRow;
    $row->forceFill([
        'id' => random_int(1, 100000), 'organisation_id' => $orgId, 'staff_no_hash' => 'h',
        'surname_norm' => PersonName::normalise($surname), 'first_name_norm' => $first === null ? null : PersonName::normalise($first),
        'branch_ref' => $branch === null ? null : PersonName::normalise($branch), 'retired' => $retired,
    ]);

    return $row;
}

/**
 * @param  array<int, MemberListRow|null>  $lists  organisation id => row holding the hash (null: a list without it)
 */
function matcherWith(array $lists, bool $inUse = false): MemberMatcher
{
    return new MemberMatcher(new class($lists, $inUse) implements MatchSource
    {
        /** @param array<int, MemberListRow|null> $lists */
        public function __construct(private array $lists, private bool $inUse) {}

        public function staffNoInUse(int $unionId, string $hash, ?int $exceptMemberId): bool
        {
            return $this->inUse;
        }

        public function activeRows(array $organisationIds, string $hash): array
        {
            $lists = array_values(array_filter(array_keys($this->lists), fn (int $id): bool => in_array($id, $organisationIds, true)));
            $rows = array_filter($this->lists, fn (?MemberListRow $row, int $id): bool => $row !== null && in_array($id, $organisationIds, true), ARRAY_FILTER_USE_BOTH);

            return ['lists' => $lists, 'rows' => $rows];
        }
    });
}

/**
 * @param  array<string, mixed>  $overrides
 */
function matcherRules(array $overrides = []): MatchRules
{
    return new MatchRules(...[
        'autoApprove' => true,
        'fields' => ['surname'],
        'closeSurname' => false,
        'onMismatch' => MatchOutcome::Review,
        'notOnList' => MatchOutcome::Review,
        'retiredAccess' => true,
        ...$overrides,
    ]);
}

function matcherInput(string $surname = 'Okafor', ?string $first = 'Ada', bool $atBranch = true): MatchInput
{
    $union = matcherOrg(1, '/1/', OrganisationType::Union, 'Medical and Health Workers Union');
    $branch = matcherOrg(3, '/1/2/3/', OrganisationType::Branch, 'LASUTH Branch', 'LASUTH');

    return new MatchInput($union, $atBranch ? $branch : $union, 'h', $surname, $first, 7);
}

it('sends a staff number another member uses to review first', function () {
    $result = matcherWith([1 => matcherRow(1, 'Okafor')], inUse: true)->match(matcherInput(), matcherRules());

    expect($result->outcome)->toBe(MatchOutcome::Review)->and($result->reason)->toBe(MatchReason::StaffNoInUse);
});

it('sends people to review when no list is in use', function () {
    $result = matcherWith([])->match(matcherInput(), matcherRules());

    expect($result->outcome)->toBe(MatchOutcome::Review)->and($result->reason)->toBe(MatchReason::NoList);
});

it('follows the not on list rule', function () {
    $matcher = matcherWith([1 => null]);

    expect($matcher->match(matcherInput(), matcherRules())->outcome)->toBe(MatchOutcome::Review)
        ->and($matcher->match(matcherInput(), matcherRules())->reason)->toBe(MatchReason::NotOnList)
        ->and($matcher->match(matcherInput(), matcherRules(['notOnList' => MatchOutcome::Reject]))->outcome)->toBe(MatchOutcome::Reject);
});

it('approves an exact surname', function () {
    $result = matcherWith([1 => matcherRow(1, 'Ókàfor')])->match(matcherInput('okafor'), matcherRules());

    expect($result->outcome)->toBe(MatchOutcome::Approve)->and($result->reason)->toBe(MatchReason::Matched)
        ->and($result->row?->surname_norm)->toBe('okafor')->and($result->asRetired)->toBeFalse();
});

it('approves a close surname under close and sends it to review under exact', function () {
    $matcher = matcherWith([1 => matcherRow(1, 'Okafor-Nwosu')]);

    $close = $matcher->match(matcherInput('Okafor'), matcherRules(['closeSurname' => true]));
    $exact = $matcher->match(matcherInput('Okafor'), matcherRules());

    expect($close->outcome)->toBe(MatchOutcome::Approve)->and($close->reason)->toBe(MatchReason::SurnameClose)
        ->and($exact->outcome)->toBe(MatchOutcome::Review)->and($exact->reason)->toBe(MatchReason::SurnameClose);
});

it('follows the mismatch rule for a different surname', function () {
    $matcher = matcherWith([1 => matcherRow(1, 'Bello')]);

    $review = $matcher->match(matcherInput('Okafor'), matcherRules(['closeSurname' => true]));
    $reject = $matcher->match(matcherInput('Okafor'), matcherRules(['onMismatch' => MatchOutcome::Reject]));

    expect($review->outcome)->toBe(MatchOutcome::Review)->and($review->reason)->toBe(MatchReason::SurnameMismatch)
        ->and($reject->outcome)->toBe(MatchOutcome::Reject)->and($reject->reason)->toBe(MatchReason::SurnameMismatch);
});

it('checks the first name only when the union chose it', function () {
    $matcher = matcherWith([1 => matcherRow(1, 'Okafor', 'Chioma')]);

    $ignored = $matcher->match(matcherInput('Okafor', 'Ada'), matcherRules());
    $checked = $matcher->match(matcherInput('Okafor', 'Ada'), matcherRules(['fields' => ['surname', 'first_name']]));
    $same = $matcher->match(matcherInput('Okafor', 'chioma'), matcherRules(['fields' => ['surname', 'first_name']]));

    expect($ignored->outcome)->toBe(MatchOutcome::Approve)
        ->and($checked->outcome)->toBe(MatchOutcome::Review)->and($checked->reason)->toBe(MatchReason::FirstNameMismatch)
        ->and($same->outcome)->toBe(MatchOutcome::Approve);
});

it('checks the branch against the name and short name when chosen', function () {
    $rules = matcherRules(['fields' => ['surname', 'branch']]);

    $other = matcherWith([1 => matcherRow(1, 'Okafor', branch: 'Ikeja')])->match(matcherInput(), $rules);
    $short = matcherWith([1 => matcherRow(1, 'Okafor', branch: 'lasuth')])->match(matcherInput(), $rules);
    $name = matcherWith([1 => matcherRow(1, 'Okafor', branch: 'LASUTH Branch')])->match(matcherInput(), $rules);
    $ignored = matcherWith([1 => matcherRow(1, 'Okafor', branch: 'Ikeja')])->match(matcherInput(), matcherRules());

    expect($other->outcome)->toBe(MatchOutcome::Review)->and($other->reason)->toBe(MatchReason::BranchMismatch)
        ->and($short->outcome)->toBe(MatchOutcome::Approve)
        ->and($name->outcome)->toBe(MatchOutcome::Approve)
        ->and($ignored->outcome)->toBe(MatchOutcome::Approve);
});

it('approves retired people as retired only while retired members keep access', function () {
    $matcher = matcherWith([1 => matcherRow(1, 'Okafor', retired: true)]);

    $kept = $matcher->match(matcherInput(), matcherRules());
    $off = $matcher->match(matcherInput(), matcherRules(['retiredAccess' => false]));

    expect($kept->outcome)->toBe(MatchOutcome::Approve)->and($kept->reason)->toBe(MatchReason::RetiredOnList)->and($kept->asRetired)->toBeTrue()
        ->and($off->outcome)->toBe(MatchOutcome::Review)->and($off->reason)->toBe(MatchReason::RetiredOnList);
});

it('sends a match to review when auto-approve is never', function () {
    $result = matcherWith([1 => matcherRow(1, 'Okafor')])->match(matcherInput(), matcherRules(['autoApprove' => false]));

    expect($result->outcome)->toBe(MatchOutcome::Review)->and($result->reason)->toBe(MatchReason::Matched);
});

it('uses the nearest list over the union one', function () {
    $matcher = matcherWith([1 => matcherRow(1, 'Okafor'), 3 => matcherRow(3, 'Bello')]);

    $result = $matcher->match(matcherInput('Okafor'), matcherRules());

    expect($result->reason)->toBe(MatchReason::SurnameMismatch)->and($result->row?->organisation_id)->toBe(3);
});

it('falls back to a list above when the nearest one does not hold the number', function () {
    $result = matcherWith([1 => matcherRow(1, 'Okafor'), 2 => null])->match(matcherInput('Okafor'), matcherRules());

    expect($result->outcome)->toBe(MatchOutcome::Approve)->and($result->row?->organisation_id)->toBe(1);
});

it('lists the organisation chain nearest first, stopping at the union', function () {
    $input = matcherInput();

    expect($input->chain())->toBe([3, 2, 1])
        ->and(matcherInput(atBranch: false)->chain())->toBe([1]);
});
