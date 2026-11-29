<?php

declare(strict_types=1);

use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Support\OrgAccess;

beforeEach(function () {
    $this->tree = $this->organisationTree();
});

it('lets a role held at the union act on its branch, not on a sibling union', function () {
    $admin = $this->orgUser($this->tree['union'], ['orgs.portal.access', 'orgs.team.manage']);

    expect(OrgAccess::allows($admin, 'orgs.team.manage', $this->tree['union']))->toBeTrue()
        ->and(OrgAccess::allows($admin, 'orgs.team.manage', $this->tree['council']))->toBeTrue()
        ->and(OrgAccess::allows($admin, 'orgs.team.manage', $this->tree['branch']))->toBeTrue()
        ->and(OrgAccess::allows($admin, 'orgs.team.manage', $this->tree['other_union']))->toBeFalse()
        ->and(OrgAccess::allows($admin, 'orgs.team.manage', $this->tree['other_branch']))->toBeFalse()
        ->and(OrgAccess::allows($admin, 'orgs.agreement.accept', $this->tree['union']))->toBeFalse();
});

it('does not let a branch admin reach the union above', function () {
    $admin = $this->orgUser($this->tree['branch'], ['orgs.portal.access', 'orgs.dashboard.view']);

    expect(OrgAccess::allows($admin, 'orgs.dashboard.view', $this->tree['branch']))->toBeTrue()
        ->and(OrgAccess::allows($admin, 'orgs.dashboard.view', $this->tree['council']))->toBeFalse()
        ->and(OrgAccess::allows($admin, 'orgs.dashboard.view', $this->tree['union']))->toBeFalse()
        ->and(OrgAccess::canEnter($admin, $this->tree['branch']))->toBeTrue()
        ->and(OrgAccess::canEnter($admin, $this->tree['union']))->toBeFalse();
});

it('needs orgs.scope.all as well for platform staff', function () {
    $without = $this->staff(['core.admin.access', 'orgs.dashboard.view']);
    $with = $this->staff(['core.admin.access', 'orgs.dashboard.view', 'orgs.scope.all']);
    $scopeOnly = $this->staff(['core.admin.access', 'orgs.scope.all']);

    expect(OrgAccess::allows($without, 'orgs.dashboard.view', $this->tree['branch']))->toBeFalse()
        ->and(OrgAccess::allows($with, 'orgs.dashboard.view', $this->tree['branch']))->toBeTrue()
        ->and(OrgAccess::allows($with, 'orgs.dashboard.view', $this->tree['other_union']))->toBeTrue()
        ->and(OrgAccess::allows($scopeOnly, 'orgs.dashboard.view', $this->tree['branch']))->toBeFalse();
});

it('does not count a platform role given with an organisation team', function () {
    $user = $this->orgUser($this->tree['union'], []);
    $platform = Spatie\Permission\Models\Role::findOrCreate('Platform helper', 'web');
    $platform->givePermissionTo('orgs.dashboard.view');
    App\Support\Permissions\PlatformPermission::asTeam($user, $this->tree['union']->id, fn () => $user->assignRole($platform));

    expect(OrgAccess::allows($user, 'orgs.dashboard.view', $this->tree['union']))->toBeFalse();
});

it('denies the whole tree of a suspended union', function () {
    $admin = $this->orgUser($this->tree['union'], ['orgs.portal.access', 'orgs.dashboard.view']);
    $this->tree['union']->forceFill(['status' => OrganisationStatus::Suspended])->save();

    expect(OrgAccess::allows($admin, 'orgs.dashboard.view', $this->tree['union']->fresh()))->toBeFalse()
        ->and(OrgAccess::allows($admin, 'orgs.dashboard.view', $this->tree['branch']))->toBeFalse()
        ->and(OrgAccess::canEnter($admin, $this->tree['union']->fresh()))->toBeFalse();
});

it('lists only the person\'s usable organisations, in two queries', function () {
    $admin = $this->orgUser($this->tree['branch'], ['orgs.portal.access']);
    Modules\Orgs\Models\OrgUser::query()->create(['organisation_id' => $this->tree['other_branch']->id, 'user_id' => $admin->id]);
    Modules\Orgs\Models\OrgUser::query()->create(['organisation_id' => $this->tree['council']->id, 'user_id' => $admin->id]);
    $this->orgUser($this->tree['other_union'], ['orgs.portal.access']);
    $this->tree['other_union']->forceFill(['status' => OrganisationStatus::Suspended])->save();

    $list = null;
    $this->assertQueryCountBelow(2, function () use ($admin, &$list) {
        $list = OrgAccess::organisationsFor($admin);
    });

    expect($list->pluck('id')->all())->toBe([$this->tree['council']->id, $this->tree['branch']->id]);
});
