<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Role;

/**
 * The partner role templates (ADR-038) and lookups. RolesSeeder seeds them;
 * owners may change their permissions in the roles editor or add more partner
 * roles. Code checks permissions through PartnerAccess, never these names.
 */
final class PartnerRoles
{
    public const string OWNER = 'Partner owner';

    public const string MANAGER = 'Business manager';

    public const string FINANCE = 'Partner finance';

    public const string CASHIER = 'Cashier';

    public const string DEVELOPER = 'Developer';

    public const array NAMES = [self::OWNER, self::MANAGER, self::FINANCE, self::CASHIER, self::DEVELOPER];

    /** The default permissions of each template. */
    public const array TEMPLATES = [
        self::OWNER => [
            'partners.portal.access', 'partners.business.manage', 'partners.brands.manage', 'partners.locations.manage',
            'partners.agreements.sign', 'partners.bank.manage', 'partners.team.manage',
            // Deals (M5 S5.10, ADR-044).
            'offers.deals.manage', 'offers.codes.check', 'offers.redemptions.view', 'offers.redemptions.reverse',
            'offers.reviews.reply', 'offers.enquiries.answer',
        ],
        self::MANAGER => ['partners.portal.access', 'partners.business.manage', 'partners.brands.manage', 'partners.locations.manage',
            'offers.deals.manage', 'offers.codes.check', 'offers.redemptions.view', 'offers.redemptions.reverse',
            'offers.reviews.reply', 'offers.enquiries.answer'],
        self::FINANCE => ['partners.portal.access', 'partners.bank.manage', 'offers.redemptions.view'],
        self::CASHIER => ['partners.portal.access', 'offers.codes.check'],
        self::DEVELOPER => ['partners.portal.access'],
    ];

    /**
     * A partner role by name.
     *
     * @throws ModelNotFoundException
     */
    public static function find(string $name): Role
    {
        return self::query()->where('name', $name)->firstOrFail();
    }

    /**
     * Every partner role, id => name, by name.
     *
     * @return array<int, string>
     */
    public static function options(): array
    {
        /** @var array<int, string> */
        return self::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return Builder<Role>
     */
    private static function query(): Builder
    {
        return Role::query()->where('guard_name', Roles::GUARD)->whereNull('organisation_id')
            ->where('context', RoleContext::Partner->value);
    }
}
