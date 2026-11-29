<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Orgs\Actions\CreateOrganisation;
use Modules\Orgs\Actions\SetOrganisationStatus;
use Modules\Orgs\Actions\UpdateOrganisation;
use Modules\Orgs\Data\OrganisationData;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Exceptions\InvalidOrganisationParent;
use Modules\Orgs\Models\Organisation;

function makeOrg(OrganisationType $type, string $name, ?Organisation $parent = null, ?string $shortName = null): Organisation
{
    return app(CreateOrganisation::class)->handle('system', new OrganisationData(type: $type, name: $name, parent: $parent, shortName: $shortName));
}

it('builds paths and depths down the tree', function () {
    $federation = makeOrg(OrganisationType::Federation, 'Nigeria Labour Congress');
    $union = makeOrg(OrganisationType::Union, 'Medical and Health Workers Union', $federation, 'MHWUN');
    $council = makeOrg(OrganisationType::Council, 'Lagos State Council', $union);
    $zone = makeOrg(OrganisationType::Council, 'Ikeja Zone', $council);
    $branch = makeOrg(OrganisationType::Branch, 'LASUTH Branch', $zone);

    expect($federation->path)->toBe("/{$federation->id}/")->and($federation->depth)->toBe(0)
        ->and($union->path)->toBe("/{$federation->id}/{$union->id}/")->and($union->depth)->toBe(1)
        ->and($council->depth)->toBe(2)->and($zone->depth)->toBe(3)
        ->and($branch->path)->toBe("/{$federation->id}/{$union->id}/{$council->id}/{$zone->id}/{$branch->id}/")
        ->and($branch->depth)->toBe(4)
        ->and($branch->ancestorIds())->toBe([$federation->id, $union->id, $council->id, $zone->id])
        ->and($branch->fresh()?->path)->toBe($branch->path);
});

it('refuses a union under a branch and a branch at the top', function () {
    $union = makeOrg(OrganisationType::Union, 'NUT');
    $branch = makeOrg(OrganisationType::Branch, 'Ikeja Branch', $union);

    expect(fn () => makeOrg(OrganisationType::Union, 'Bad', $branch))->toThrow(InvalidOrganisationParent::class)
        ->and(fn () => makeOrg(OrganisationType::Branch, 'Orphan'))->toThrow(InvalidOrganisationParent::class)
        ->and(Organisation::query()->count())->toBe(2);
});

it('returns the subtree within a tree, not a sibling union', function () {
    $tree = $this->organisationTree();

    $ids = Organisation::query()->withinTree($tree['union'])->pluck('id')->sort()->values()->all();

    expect($ids)->toBe(collect([$tree['union'], $tree['council'], $tree['branch']])->pluck('id')->sort()->values()->all())
        ->and(Organisation::query()->withinTree($tree['other_union'])->pluck('id')->sort()->values()->all())
        ->toBe([$tree['other_union']->id, $tree['other_branch']->id])
        ->and(Organisation::query()->withinTree($tree['branch'])->pluck('id')->all())->toBe([$tree['branch']->id]);
});

it('finds the union of a branch', function () {
    $tree = $this->organisationTree();

    expect($tree['branch']->union()?->id)->toBe($tree['union']->id)
        ->and($tree['union']->union()?->id)->toBe($tree['union']->id)
        ->and($tree['federation']->union())->toBeNull();
});

it('adds -2 to a slug that is taken', function () {
    $a = makeOrg(OrganisationType::Union, 'Nigeria Union of Teachers', shortName: 'NUT');
    $b = makeOrg(OrganisationType::Union, 'National Union of Tailors', shortName: 'NUT');
    $c = makeOrg(OrganisationType::Union, 'Nurses United Today', shortName: 'nut');

    expect($a->slug)->toBe('nut')->and($b->slug)->toBe('nut-2')->and($c->slug)->toBe('nut-3');
});

it('audits create and update with before and after', function () {
    $union = makeOrg(OrganisationType::Union, 'NUT');
    $staff = $this->staff(['orgs.organisations.manage', 'orgs.scope.all']);

    app(UpdateOrganisation::class)->handle($staff, $union, new OrganisationData(type: OrganisationType::Union, name: 'Nigeria Union of Teachers', state: 'LA'));

    $created = AuditEntry::query()->where('action', 'orgs.organisation.created')->sole();
    $updated = AuditEntry::query()->where('action', 'orgs.organisation.updated')->sole();
    expect($created->after)->toMatchArray(['name' => 'NUT', 'type' => 'union', 'parent' => null, 'slug' => 'nut', 'state' => null])
        ->and($updated->before)->toMatchArray(['name' => 'NUT', 'state' => null])
        ->and($updated->after)->toMatchArray(['name' => 'Nigeria Union of Teachers', 'state' => 'LA'])
        ->and($updated->actor_id)->toBe($staff->id)
        ->and($union->refresh()->name)->toBe('Nigeria Union of Teachers');
});

it('needs orgs.organisations.manage', function () {
    $staff = $this->staff(['orgs.organisations.view']);

    expect(fn () => app(CreateOrganisation::class)->handle($staff, new OrganisationData(type: OrganisationType::Union, name: 'NUT')))
        ->toThrow(AuthorizationException::class);
});

it('audits a status change; a suspended union makes its branch not usable', function () {
    $tree = $this->organisationTree();
    $staff = $this->staff(['orgs.organisations.manage', 'orgs.scope.all']);
    expect($tree['branch']->isUsable())->toBeTrue();

    app(SetOrganisationStatus::class)->handle($staff, $tree['union'], OrganisationStatus::Suspended, 'Unpaid dues');

    $entry = AuditEntry::query()->where('action', 'orgs.organisation.status_changed')->sole();
    expect($entry->before)->toBe(['status' => 'active'])
        ->and($entry->after)->toBe(['status' => 'suspended'])
        ->and($entry->meta['reason'])->toBe('Unpaid dues')
        ->and($tree['branch']->fresh()?->isUsable())->toBeFalse()
        ->and($tree['union']->fresh()?->isUsable())->toBeFalse()
        ->and($tree['other_branch']->fresh()?->isUsable())->toBeTrue();
});

it('cannot change the parent with UpdateOrganisation', function () {
    $tree = $this->organisationTree();

    app(UpdateOrganisation::class)->handle('system', $tree['branch'], new OrganisationData(
        type: OrganisationType::Union,
        name: 'Renamed Branch',
        parent: $tree['other_union'],
    ));

    $branch = $tree['branch']->fresh();
    expect($branch?->name)->toBe('Renamed Branch')
        ->and($branch?->parent_id)->toBe($tree['council']->id)
        ->and($branch?->type)->toBe(OrganisationType::Branch)
        ->and($branch?->path)->toBe($tree['branch']->path);
});

it('refuses a second organisation with the same name under the same parent', function () {
    $tree = $this->organisationTree();

    expect(fn () => makeOrg(OrganisationType::Branch, 'LASUTH Branch', $tree['council']))
        ->toThrow(Illuminate\Validation\ValidationException::class, 'There is already an organisation called LASUTH Branch here.')
        ->and(fn () => app(UpdateOrganisation::class)->handle('system', $tree['other_union'], new OrganisationData(type: OrganisationType::Union, name: 'Medical and Health Workers Union')))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    expect(makeOrg(OrganisationType::Branch, 'LASUTH Branch', $tree['other_union'])->name)->toBe('LASUTH Branch');
});
