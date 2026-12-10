<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\Partner;

/**
 * The active Partner owner accounts of a partner (S5.05), and the people
 * holding a permission there (S5.06), for decisions they are told about.
 */
final class PartnerOwners
{
    /**
     * @return list<User>
     */
    public static function of(Partner $partner): array
    {
        return array_values(User::query()
            ->join('partner_user', 'partner_user.user_id', '=', 'users.id')
            ->where('partner_user.partner_id', $partner->id)
            ->where('partner_user.status', PartnerUserStatus::Active->value)
            ->where('partner_user.role_id', PartnerRoles::find(PartnerRoles::OWNER)->id)
            ->where('users.status', UserStatus::Active->value)
            ->select('users.*')
            ->get()->all());
    }

    /**
     * The active people of the partner whose role there holds the permission (S5.06).
     *
     * @return list<User>
     */
    public static function withPermission(Partner $partner, string $permission): array
    {
        $people = User::query()
            ->join('partner_user', 'partner_user.user_id', '=', 'users.id')
            ->where('partner_user.partner_id', $partner->id)
            ->where('partner_user.status', PartnerUserStatus::Active->value)
            ->where('users.status', UserStatus::Active->value)
            ->orderBy('users.id')
            ->select('users.*')
            ->get();

        return array_values($people->filter(fn (User $user): bool => PartnerAccess::allows($user, $permission, $partner))->all());
    }
}
