<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\LocationAccess;

/**
 * Sets the shops a person works at (S5.08, PTR-08): every shop, or a chosen
 * list of the partner's open locations (at least one). A location of another
 * partner, or a closed one, is refused. Runs inside the caller's transaction;
 * the caller audits and checks rights.
 */
final readonly class SetPartnerUserLocations
{
    /**
     * @param  list<int>  $locationIds
     *
     * @throws ValidationException `locations`
     */
    public function handle(PartnerUser $row, bool $allLocations, array $locationIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $locationIds)));
        if (! $allLocations) {
            $found = PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)
                ->where('partner_id', $row->partner_id)->where('status', LocationStatus::Active->value)
                ->whereKey($ids)->count();
            if ($ids === [] || $found !== count($ids)) {
                throw ValidationException::withMessages(['locations' => __('partners.team.errors.locations')]);
            }
        }

        $row->forceFill(['all_locations' => $allLocations])->save();
        // Rows of shops no longer chosen are removed; when all shops are chosen the list is kept for history.
        if (! $allLocations) {
            DB::table('partner_user_locations')->where('partner_user_id', $row->id)->whereNotIn('location_id', $ids)->delete();
            DB::table('partner_user_locations')->insertOrIgnore(array_map(fn (int $id): array => ['partner_user_id' => $row->id, 'location_id' => $id], $ids));
        }

        if ($row->user !== null) {
            LocationAccess::forget($row->user);
        }
    }

    /**
     * The ids of the shops chosen for a person (empty when they work at all shops).
     *
     * @return list<int>
     */
    public static function chosen(PartnerUser $row): array
    {
        if ($row->all_locations) {
            return [];
        }

        return array_values(array_map(fn (mixed $id): int => (int) $id, DB::table('partner_user_locations')->where('partner_user_id', $row->id)->pluck('location_id')->all()));
    }
}
