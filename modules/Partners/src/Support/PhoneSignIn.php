<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Phone-code sign-in for cashier roles (S5.09, ADR-048, SECURITY §1): only a
 * person whose partner role holds nothing beyond ALLOWED may sign in with a
 * text code, and such a session reaches only the cashier routes (S5.16), their
 * own checks (S5.17) and sign-out. Everyone else keeps email, password and the
 * authenticator.
 */
final class PhoneSignIn
{
    /** Permissions a role may hold and still sign in by phone. */
    public const array ALLOWED = ['partners.portal.access', 'offers.codes.check'];

    /** Session key: the partner_user id the phone session started from. */
    public const string SESSION_KEY = 'partners.phone_session';

    /** Session key: the phone hash, so the tenant menu lists only the partners where this phone checks codes. */
    public const string HASH_KEY = 'partners.phone_hash';

    /** Routes a phone session may open (names under filament.partner.). The cashier screen and redemptions come in S5.16 and S5.17. */
    public const array ROUTES = ['offers.check', 'offers.check.store', 'resources.redemptions.index', 'auth.logout'];

    /** The cashier screen, where a phone session lands. */
    public const string LANDING = 'filament.partner.offers.check';

    public static function enabled(): bool
    {
        return setting('partners.portal.phone_sign_in') !== false;
    }

    /**
     * Whether the row's role holds only allowed permissions, on an active row and account at an open partner.
     */
    public static function eligible(PartnerUser $row): bool
    {
        $role = $row->role;
        if ($role === null || RoleContext::of($role) !== RoleContext::Partner || $row->status !== PartnerUserStatus::Active) {
            return false;
        }
        $user = $row->user;
        $partner = $row->partner;
        if ($user === null || $user->type !== UserType::Partner || $user->status !== UserStatus::Active
            || $partner === null || $partner->status === PartnerStatus::Offboarded || $partner->trashed()) {
            return false;
        }

        $names = $role->relationLoaded('permissions') ? $role->permissions->pluck('name') : $role->permissions()->pluck('name');

        return self::roleEligible(array_values($names->map(fn (mixed $name): string => (string) $name)->all()));
    }

    /**
     * @param  list<string>  $permissions
     */
    public static function roleEligible(array $permissions): bool
    {
        return $permissions !== [] && array_diff($permissions, self::ALLOWED) === [];
    }

    /**
     * The active rows holding a phone hash whose role may sign in by phone.
     *
     * @return Collection<int, PartnerUser>
     */
    public static function rowsFor(string $phoneHash): Collection
    {
        return PartnerUser::query()->withoutGlobalScope(PartnerScope::class)
            ->where('phone_hash', $phoneHash)->where('status', PartnerUserStatus::Active->value)
            ->with(['role.permissions', 'user', 'partner'])->orderBy('id')->get()
            ->filter(fn (PartnerUser $row): bool => self::eligible($row))->values()->toBase();
    }

    /**
     * Whether this request's session was started with a phone code.
     */
    public static function isPhoneSession(?Request $request = null): bool
    {
        $request ??= request();

        return $request->hasSession() && $request->session()->has(self::SESSION_KEY);
    }
}
