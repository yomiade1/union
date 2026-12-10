<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Support\Roles;
use Modules\Partners\Support\PartnerRoles;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The default platform, organisation and partner roles (docs/SECURITY.md §3). Owner is
 * kept in step by permissions:sync. Later modules add their permissions to these
 * roles in their own seeders. Safe to run again: existing roles get these
 * permissions added. Organisation roles are templates (no organisation); a
 * person holds one in an organisation (ADR-028).
 */
final class RolesSeeder extends Seeder
{
    /** Permissions an Admin does not get. */
    private const array NOT_FOR_ADMIN = ['identity.roles.manage', 'core.system.manage', 'core.modules.manage'];

    /** @var array<string, list<string>> */
    private const array ROLES = [
        'Content editor' => ['core.admin.access', 'core.translations.manage', 'core.ui.view', 'offers.reviews.moderate', 'offers.featured.manage'],
        'Support lead' => ['core.admin.access'],
        'Support advisor' => ['core.admin.access', 'offers.reports.manage'],
        'Finance' => ['core.admin.access'],
        'Compliance' => ['core.admin.access', 'core.audit.view', 'members.data_requests.manage', 'partners.checks.view'],
        // Platform staff who look after partners (SECURITY §3); not the partner role Business manager.
        'Partner manager' => [
            'core.admin.access', 'partners.partners.view', 'partners.partners.manage', 'partners.applications.review',
            'partners.requirements.waive', 'partners.checks.view', 'partners.reviews.assign', 'partners.reviews.decide',
            'partners.changes.review', 'offers.offers.view', 'offers.offers.review', 'offers.offers.manage', 'offers.reports.manage',
        ],
    ];

    /** @var array<string, list<string>> */
    private const array ORGANISATION_ROLES = [
        'Union admin' => [
            'orgs.portal.access', 'orgs.dashboard.view', 'orgs.team.manage', 'orgs.agreement.accept',
            'members.members.view', 'members.approvals.manage', 'members.lists.manage', 'members.settings.manage',
            'offers.union_rules.manage', 'offers.services.view', 'offers.services.enquire',
        ],
        'Branch admin' => ['orgs.portal.access', 'orgs.dashboard.view', 'members.members.view', 'members.approvals.manage', 'offers.services.view'],
    ];

    public function run(): void
    {
        Artisan::call('permissions:sync');

        $all = Permission::query()->where('guard_name', Roles::GUARD)->pluck('name')->all();

        $this->role('Admin', RoleContext::Platform)->givePermissionTo(array_values(array_diff($all, self::NOT_FOR_ADMIN)));

        foreach (self::ROLES as $name => $permissions) {
            $this->role($name, RoleContext::Platform)->givePermissionTo($permissions);
        }

        foreach (self::ORGANISATION_ROLES as $name => $permissions) {
            $this->role($name, RoleContext::Organisation)->givePermissionTo($permissions);
        }

        // Partner role templates, held through partner_user.role_id, never assigned (ADR-038).
        foreach (PartnerRoles::TEMPLATES as $name => $permissions) {
            $this->role($name, RoleContext::Partner)->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function role(string $name, RoleContext $context): Role
    {
        /** @var Role $role */
        $role = Role::findOrCreate($name, Roles::GUARD);
        $role->forceFill(['context' => $context->value])->save();

        return $role;
    }
}
