<?php

declare(strict_types=1);

namespace Modules\Partners\Support;

use ArrayObject;
use Illuminate\Database\Eloquent\Collection;
use Modules\Identity\Models\User;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Scopes\PartnerScope;
use WeakReference;

/**
 * The shops a person works at (S5.08, PTR-08): every open location of the
 * partner when their row says all_locations, else the open ones joined to
 * their row in partner_user_locations. A removed row, or someone who may not
 * enter the partner, has none. One query per person and partner per request
 * (memo like PartnerAccess); call forget() after changing a row.
 */
final class LocationAccess
{
    /** Container key of the per-request memo (scoped in PartnersServiceProvider). */
    public const string MEMO = 'partners.location_access.memo';

    /**
     * @return Collection<int, PartnerLocation>
     */
    public static function locationsFor(User $user, Partner $partner): Collection
    {
        if (! PartnerAccess::canEnter($user, $partner)) {
            return new Collection;
        }

        $memo = self::memo();
        $key = $user->id.':'.$partner->id;
        if (! isset($memo[$key])) {
            $memo[$key] = PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)
                ->where('partner_locations.partner_id', $partner->id)
                ->where('partner_locations.status', LocationStatus::Active->value)
                ->whereExists(fn ($q) => $q->from('partner_user')
                    ->whereColumn('partner_user.partner_id', 'partner_locations.partner_id')
                    ->where('partner_user.user_id', $user->id)
                    ->where('partner_user.status', PartnerUserStatus::Active->value)
                    ->where(fn ($w) => $w->where('partner_user.all_locations', true)->orWhereExists(fn ($l) => $l->from('partner_user_locations')
                        ->whereColumn('partner_user_locations.partner_user_id', 'partner_user.id')
                        ->whereColumn('partner_user_locations.location_id', 'partner_locations.id'))))
                ->orderBy('partner_locations.name')->orderBy('partner_locations.id')
                ->get();
        }

        /** @var Collection<int, PartnerLocation> */
        return $memo[$key];
    }

    public static function allows(User $user, Partner $partner, PartnerLocation $location): bool
    {
        return $location->partner_id === $partner->id && self::locationsFor($user, $partner)->contains('id', $location->id);
    }

    /**
     * Forgets what this request knows about the person's shops.
     */
    public static function forget(User $user): void
    {
        $memo = self::memo();
        foreach (array_keys($memo->getArrayCopy()) as $key) {
            if (str_starts_with((string) $key, $user->id.':')) {
                unset($memo[$key]);
            }
        }
    }

    /**
     * @return ArrayObject<string, mixed>
     */
    private static function memo(): ArrayObject
    {
        /** @var ArrayObject<string, mixed> $memo */
        $memo = app(self::MEMO);
        $request = app('request');
        $owner = $memo['__request'] ?? null;
        if (! $owner instanceof WeakReference || $owner->get() !== $request) {
            $memo->exchangeArray(['__request' => WeakReference::create($request)]);
        }

        return $memo;
    }
}
