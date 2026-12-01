<?php

declare(strict_types=1);

use Modules\Orgs\Actions\CreateOrganisation;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\UnionSearch;

/**
 * @param  array<string, mixed>  $attributes
 */
function searchOrg(OrganisationType $type, string $name, ?Organisation $parent = null, ?string $short = null, array $attributes = []): Organisation
{
    $org = app(CreateOrganisation::class)->handle('system', new OrganisationData(
        type: $type, name: $name, parent: $parent, shortName: $short, state: 'LA',
    ));
    $org->forceFill([
        'status' => OrganisationStatus::Active,
        ...($type === OrganisationType::Union ? ['agreement_version' => 'draft-1', 'agreement_accepted_at' => now()] : []),
        ...$attributes,
    ])->save();

    return $org;
}

/**
 * @return list<string>
 */
function unionNames(string $query): array
{
    return app(UnionSearch::class)->search($query)->pluck('name')->all();
}

it('finds a union by part of its name', function () {
    searchOrg(OrganisationType::Union, 'Allied Teachers Union');
    searchOrg(OrganisationType::Union, 'Medical and Health Workers Union');

    expect(unionNames('teach'))->toBe(['Allied Teachers Union']);
});

it('still finds a union when the name is mistyped', function () {
    searchOrg(OrganisationType::Union, 'Allied Teachers Union');

    expect(unionNames('Teachrs'))->toBe(['Allied Teachers Union'])
        ->and(unionNames('  alied teachers '))->toBe(['Allied Teachers Union']);
});

it('finds a union by its short name', function () {
    searchOrg(OrganisationType::Union, 'Medical and Health Workers Union', short: 'MHWUN');
    searchOrg(OrganisationType::Union, 'Allied Teachers Union');

    expect(unionNames('mhwun'))->toBe(['Medical and Health Workers Union']);
});

it('returns nothing for fewer than 2 characters', function () {
    searchOrg(OrganisationType::Union, 'Allied Teachers Union');

    expect(unionNames('a'))->toBe([])
        ->and(unionNames('  '))->toBe([]);
});

it('treats % and _ in the query as plain text', function () {
    searchOrg(OrganisationType::Union, 'Allied Teachers Union');

    expect(unionNames('%%'))->toBe([])
        ->and(unionNames('__'))->toBe([]);
});

it('leaves out onboarding, suspended and agreement-not-accepted unions', function () {
    searchOrg(OrganisationType::Union, 'Teachers Union Active');
    searchOrg(OrganisationType::Union, 'Teachers Union Onboarding', attributes: ['status' => OrganisationStatus::Onboarding]);
    searchOrg(OrganisationType::Union, 'Teachers Union Suspended', attributes: ['status' => OrganisationStatus::Suspended]);
    searchOrg(OrganisationType::Union, 'Teachers Union Unsigned', attributes: ['agreement_accepted_at' => null]);
    searchOrg(OrganisationType::Union, 'Teachers Union Deleted')->delete();

    expect(unionNames('teachers union'))->toBe(['Teachers Union Active']);
});

it('leaves out a union under a suspended federation', function () {
    $federation = searchOrg(OrganisationType::Federation, 'Nigeria Labour Congress');
    searchOrg(OrganisationType::Union, 'Allied Teachers Union', $federation);
    searchOrg(OrganisationType::Union, 'Allied Teachers Guild');
    $federation->forceFill(['status' => OrganisationStatus::Suspended])->save();

    expect(unionNames('allied teachers'))->toBe(['Allied Teachers Guild']);
});

it('never returns federations, councils or branches', function () {
    $federation = searchOrg(OrganisationType::Federation, 'Teachers Federation');
    $union = searchOrg(OrganisationType::Union, 'Teachers Union', $federation);
    $council = searchOrg(OrganisationType::Council, 'Teachers Council', $union);
    searchOrg(OrganisationType::Branch, 'Teachers Branch', $council);

    expect(unionNames('teachers'))->toBe(['Teachers Union']);
});

it('returns at most 8 unions', function () {
    foreach (range(1, 10) as $i) {
        searchOrg(OrganisationType::Union, "Teachers Union {$i}");
    }

    expect(unionNames('teachers'))->toHaveCount(UnionSearch::LIMIT)
        ->and(UnionSearch::LIMIT)->toBe(8);
});

it('orders the closest match first, then by name', function () {
    searchOrg(OrganisationType::Union, 'Union of Teaching Hospital Staff');
    searchOrg(OrganisationType::Union, 'Technical Teachers Association');
    searchOrg(OrganisationType::Union, 'Allied Teachers Union');

    expect(unionNames('teachers'))->toBe(['Allied Teachers Union', 'Technical Teachers Association', 'Union of Teaching Hospital Staff']);
});

it('lists the branches of a union at any depth, not councils, ordered by name', function () {
    $union = searchOrg(OrganisationType::Union, 'Allied Teachers Union');
    $council = searchOrg(OrganisationType::Council, 'Lagos State Council', $union);
    searchOrg(OrganisationType::Branch, 'Surulere Branch', $council);
    searchOrg(OrganisationType::Branch, 'Agege Branch', $union);
    searchOrg(OrganisationType::Branch, 'Ikeja Branch', $council);
    searchOrg(OrganisationType::Branch, 'Closed Branch', $council, attributes: ['status' => OrganisationStatus::Suspended]);
    $other = searchOrg(OrganisationType::Union, 'Medical Workers Union');
    searchOrg(OrganisationType::Branch, 'Badagry Branch', $other);

    $search = app(UnionSearch::class);

    expect($search->branchesOf($union)->pluck('name')->all())->toBe(['Agege Branch', 'Ikeja Branch', 'Surulere Branch'])
        ->and($search->branchesOf($other)->pluck('name')->all())->toBe(['Badagry Branch'])
        ->and($search->branchesOf(searchOrg(OrganisationType::Union, 'Lone Union'))->all())->toBe([]);
});

it('leaves out branches under a suspended council', function () {
    $union = searchOrg(OrganisationType::Union, 'Allied Teachers Union');
    $council = searchOrg(OrganisationType::Council, 'Lagos State Council', $union);
    searchOrg(OrganisationType::Branch, 'Ikeja Branch', $council);
    searchOrg(OrganisationType::Branch, 'Agege Branch', $union);
    $council->forceFill(['status' => OrganisationStatus::Suspended])->save();

    expect(app(UnionSearch::class)->branchesOf($union)->pluck('name')->all())->toBe(['Agege Branch']);
});

it('labels each union with its state and branch count in one query', function () {
    $one = searchOrg(OrganisationType::Union, 'Allied Teachers Union');
    searchOrg(OrganisationType::Branch, 'Ikeja Branch', $one);
    $many = searchOrg(OrganisationType::Union, 'Technical Teachers Association', attributes: ['state' => null]);
    $council = searchOrg(OrganisationType::Council, 'Lagos State Council', $many);
    searchOrg(OrganisationType::Branch, 'Agege Branch', $many);
    searchOrg(OrganisationType::Branch, 'Ikeja Branch', $council);
    searchOrg(OrganisationType::Union, 'Teachers Guild', attributes: ['state' => 'KN']);

    $search = app(UnionSearch::class);
    $labels = [];
    // Copy overrides load once per language group per request: not part of the count.
    __('members.union.national');
    __('orgs.states.LA');
    $this->assertQueryCountBelow(4, function () use ($search, &$labels): void {
        $results = $search->search('teach');
        $labels = $results->mapWithKeys(fn (Organisation $union): array => [$union->name => $search->label($union)])->all();
    });

    expect($labels)->toEqual([
        'Allied Teachers Union' => 'Lagos · 1 branch',
        'Technical Teachers Association' => 'National · 2 branches',
        'Teachers Guild' => 'Kano · 0 branches',
    ]);
});
