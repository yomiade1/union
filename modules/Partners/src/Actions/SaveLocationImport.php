<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Core\Tabular\UnreadableTable;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checklist\Handlers\LocationsTask;
use Modules\Partners\Enums\LocationImportStatus;
use Modules\Partners\Enums\LocationRowOutcome;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Locations\LocationPreview;
use Modules\Partners\Locations\OpeningHours;
use Modules\Partners\Models\LocationImport;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Saves a mapped location import in one transaction (S4.21, PTR-04):
 * partners.locations.manage at the partner while it is editable or live.
 * The whole file is checked again (LocationPreview, with the partner row
 * locked so nothing changes under it); new rows are added, update rows
 * change the location with the same reference (name, address and state,
 * and LGA, brand, phone, coordinates and hours when the file gives them),
 * duplicates and problems are skipped. Refused when the new rows would take
 * the partner past partners.locations.max open locations. Then the import is
 * `saved` with its counts, its file expires now, audit
 * partners.location_import.saved, and the locations task is refreshed.
 */
final readonly class SaveLocationImport
{
    public function __construct(private ConnectionInterface $db, private Audit $audit, private LocationsTask $task) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException `locations` (in review, over the limit) or `file` (the file is gone)
     * @throws LogicException unless the import is `mapped`
     */
    public function handle(User $actor, LocationImport $import): LocationImport
    {
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($import->partner_id);
        SaveLocation::authorise($actor, $partner);

        $saved = $this->db->transaction(function () use ($actor, $partner, $import): LocationImport {
            // One writer per partner at a time, as SaveLocation: the duplicate check and the limit hold.
            Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->first();
            $locked = LocationImport::query()->withoutGlobalScope(PartnerScope::class)->with('media')->lockForUpdate()->findOrFail($import->id);
            if ($locked->status !== LocationImportStatus::Mapped) {
                throw new LogicException('Only a mapped import can be saved.');
            }

            $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];
            $new = [];
            $updates = [];

            try {
                foreach (LocationPreview::each($locked) as $result) {
                    match ($result->outcome) {
                        LocationRowOutcome::New => $new[] = $result->values,
                        LocationRowOutcome::Update => $updates[(int) $result->existingId] = $result->values,
                        default => $counts['skipped']++,
                    };
                }
            } catch (UnreadableTable) {
                throw ValidationException::withMessages(['file' => __('partners.locations.import.errors.gone')]);
            }

            $open = PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)
                ->where('partner_id', $partner->id)->where('status', LocationStatus::Active->value)->count();
            if ($new !== [] && $open + count($new) > SaveLocation::max()) {
                throw ValidationException::withMessages(['locations' => __('partners.locations.import.errors.max', ['max' => SaveLocation::max()])]);
            }

            $closedWeek = OpeningHours::fromArray([])->toArray();
            foreach ($new as $values) {
                (new PartnerLocation)->forceFill([
                    'partner_id' => $partner->id,
                    'lga' => null,
                    'phone_e164' => null,
                    'lat' => null,
                    'lng' => null,
                    'brand_id' => null,
                    'hours' => $closedWeek,
                    ...$values,
                ])->save();
                $counts['created']++;
            }
            if ($updates !== []) {
                $existing = PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)
                    ->where('partner_id', $partner->id)->whereKey(array_keys($updates))->get()->keyBy('id');
                foreach ($updates as $id => $values) {
                    $location = $existing->get($id);
                    if ($location instanceof PartnerLocation) {
                        $location->forceFill($values)->save();
                        $counts['updated']++;
                    }
                }
            }

            $locked->forceFill([
                'status' => LocationImportStatus::Saved,
                'created_count' => $counts['created'],
                'updated_count' => $counts['updated'],
                'skipped_count' => $counts['skipped'],
                'saved_at' => CarbonImmutable::now(),
            ])->save();
            $locked->media?->expireAt(CarbonImmutable::now());

            $this->audit->by($actor)->record(PartnersAuditAction::LOCATION_IMPORT_SAVED, $partner, meta: [
                'partner' => $partner->ulid,
                'import' => $locked->ulid,
                'rows' => $locked->row_count,
                ...$counts,
            ]);

            return $locked;
        });

        $this->task->refreshPartner($partner);

        return $import->setRawAttributes($saved->getAttributes(), true);
    }
}
