<?php

declare(strict_types=1);

namespace Modules\Partners\Policies;

use App\Support\Permissions\PlatformPermission;
use Modules\Identity\Models\User;
use Modules\Partners\Models\Partner;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;

/**
 * A partner's own people act through PartnerAccess at that partner; platform
 * staff through platform permissions (ADR-038). Partner roles never count on
 * the platform and staff never pass PartnerAccess.
 */
final class PartnerPolicy
{
    public const string VIEW = 'partners.partners.view';

    public const string MANAGE = 'partners.partners.manage';

    public function view(User $user, Partner $partner): bool
    {
        return PartnerAccess::canEnter($user, $partner) || PlatformPermission::check($user, self::VIEW);
    }

    /**
     * The partner's details: its people while it may still change them (draft
     * or changes requested), staff with partners.partners.manage at any time.
     */
    public function update(User $user, Partner $partner): bool
    {
        return ($partner->isEditable() && PartnerAccess::allows($user, 'partners.business.manage', $partner))
            || PlatformPermission::check($user, self::MANAGE);
    }

    /**
     * A partner-owned row may be changed by a partner person holding $permission
     * there, or by staff with partners.partners.manage.
     */
    public static function changes(User $user, string $permission, Partner $partner): bool
    {
        return PartnerAccess::allows($user, $permission, $partner) || PlatformPermission::check($user, self::MANAGE);
    }

    /**
     * The partner a row belongs to, whatever the current partner context.
     */
    public static function owner(int $partnerId): ?Partner
    {
        return Partner::query()->withoutGlobalScope(PartnerScope::class)->withTrashed()->find($partnerId);
    }
}
