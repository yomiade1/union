<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Identity\Contracts\TenantDirectory;
use Modules\Identity\Models\User;
use Modules\Partners\Models\Partner;

/**
 * The partner portal's tenants (ADR-038): the person's partners, and
 * partners.portal.access at the one they open. In a phone-code session
 * (S5.09) only the partners where that phone checks codes.
 */
final class PartnerTenantDirectory implements TenantDirectory
{
    public function tenantsFor(User $user): Collection
    {
        $partners = PartnerAccess::partnersFor($user);
        $phone = self::phonePartners($user);

        return $phone === null ? $partners : $partners->filter(fn (Partner $p): bool => in_array($p->id, $phone, true))->values();
    }

    public function canEnter(User $user, Model $tenant): bool
    {
        $phone = self::phonePartners($user);

        return $tenant instanceof Partner && PartnerAccess::canEnter($user, $tenant) && ($phone === null || in_array($tenant->id, $phone, true));
    }

    /**
     * In a phone-code session (S5.09), the partners where this phone checks codes; otherwise null (no limit).
     *
     * @return list<int>|null
     */
    private static function phonePartners(User $user): ?array
    {
        if (! PhoneSignIn::isPhoneSession()) {
            return null;
        }
        $hash = request()->session()->get(PhoneSignIn::HASH_KEY);

        return is_string($hash)
            ? array_values(PhoneSignIn::rowsFor($hash)->where('user_id', $user->id)->pluck('partner_id')->map(fn (mixed $id): int => (int) $id)->all())
            : [];
    }
}
