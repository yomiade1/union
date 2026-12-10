<?php

declare(strict_types=1);

use App\Support\Permissions\PlatformPermission;
use Database\Seeders\RolesSeeder;
use Modules\Partners\Support\PartnerRoles;
use Spatie\Permission\Models\Role;

/**
 * @return list<string>
 */
function rolePermissionNames(string $role): array
{
    return Role::findByName($role, 'web')->permissions->pluck('name')->sort()->values()->all();
}

it('seeds the five partner role templates with their permissions', function () {
    $this->seed(RolesSeeder::class);

    $expected = [
        // Deal permissions since M5 S5.10.
        'Partner owner' => [
            'offers.codes.check', 'offers.deals.manage', 'offers.enquiries.answer', 'offers.redemptions.reverse', 'offers.redemptions.view',
            'offers.reviews.reply', 'partners.agreements.sign', 'partners.bank.manage', 'partners.brands.manage', 'partners.business.manage',
            'partners.locations.manage', 'partners.portal.access', 'partners.team.manage',
        ],
        'Business manager' => ['offers.codes.check', 'offers.deals.manage', 'offers.enquiries.answer', 'offers.redemptions.reverse',
            'offers.redemptions.view', 'offers.reviews.reply', 'partners.brands.manage', 'partners.business.manage', 'partners.locations.manage',
            'partners.portal.access'],
        'Partner finance' => ['offers.redemptions.view', 'partners.bank.manage', 'partners.portal.access'],
        'Cashier' => ['offers.codes.check', 'partners.portal.access'],
        'Developer' => ['partners.portal.access'],
    ];

    expect(PartnerRoles::NAMES)->toBe(array_keys($expected));
    foreach ($expected as $name => $permissions) {
        $role = Role::findByName($name, 'web');
        expect($role->getAttribute('context'))->toBe('partner')
            ->and($role->getAttribute('organisation_id'))->toBeNull()
            ->and(rolePermissionNames($name))->toBe($permissions);
    }
});

it('seeds the Partner manager platform role', function () {
    $this->seed(RolesSeeder::class);

    expect(Role::findByName('Partner manager', 'web')->getAttribute('context'))->toBe('platform')
        ->and(rolePermissionNames('Partner manager'))->toBe([
            'core.admin.access', 'offers.offers.manage', 'offers.offers.review', 'offers.offers.view', 'offers.reports.manage',
            'partners.applications.review', 'partners.changes.review', 'partners.checks.view', 'partners.partners.manage',
            'partners.partners.view', 'partners.requirements.waive', 'partners.reviews.assign', 'partners.reviews.decide',
        ]);
});

it('gives Compliance partners.checks.view', function () {
    $this->seed(RolesSeeder::class);

    expect(rolePermissionNames('Compliance'))->toContain('partners.checks.view', 'core.audit.view');
});

it('changes nothing when seeded twice', function () {
    $snapshot = fn (): array => Role::query()->with('permissions')->orderBy('name')->get()
        ->mapWithKeys(fn (Role $role): array => [$role->name => [$role->getAttribute('context'), $role->permissions->pluck('name')->sort()->values()->all()]])->all();

    $this->seed(RolesSeeder::class);
    $before = $snapshot();
    $this->seed(RolesSeeder::class);

    expect($snapshot())->toBe($before);
});

it('gives a partner role holder nothing on the platform', function () {
    $partner = $this->partner();
    $owner = $this->partnerUser($partner);

    expect(PlatformPermission::check($owner, 'partners.portal.access'))->toBeFalse()
        ->and(PlatformPermission::check($owner, 'partners.partners.view'))->toBeFalse()
        ->and($owner->can('partners.portal.access'))->toBeFalse();
    $this->assertDatabaseMissing('model_has_roles', ['model_id' => $owner->id]);
});
