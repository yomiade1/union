<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers\Partner;

use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Locations\HoursText;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Policies\PartnerLocationPolicy;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads the tenant's locations as CSV (S4.21, PTR-04): UTF-8 with a byte
 * order mark and a header row, in the columns the import reads back (state
 * by name, phone in national format, hours as HoursText). A cell a
 * spreadsheet would run as a formula (starting =, +, -, @, tab or carriage
 * return) gets an apostrophe in front. An attachment, never stored. Needs
 * partners.locations.manage at the tenant; audit partners.locations.exported
 * with the count.
 */
final class LocationExportController
{
    public const string FILE_NAME = 'locations.csv';

    public const array COLUMNS = ['name', 'address', 'state', 'lga', 'brand', 'phone', 'latitude', 'longitude', 'hours', 'reference', 'status'];

    private const int CHUNK = 500;

    public function __invoke(Request $request, Audit $audit): StreamedResponse
    {
        $user = $request->user();
        $partner = Filament::getTenant();
        abort_unless($user instanceof User && $partner instanceof Partner, 404);
        abort_unless(PartnerAccess::allows($user, PartnerLocationPolicy::MANAGE, $partner), 403);

        $query = PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $partner->id)
            ->with('brand:id,name')->orderBy('id');
        $audit->by($user)->record(PartnersAuditAction::LOCATIONS_EXPORTED, $partner, meta: [
            'partner' => $partner->ulid,
            'count' => (clone $query)->count(),
        ]);

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (string $column): string => (string) __('partners.locations.export.'.$column), self::COLUMNS), ',', '"', '');
            $query->chunk(self::CHUNK, function ($locations) use ($out): void {
                foreach ($locations as $location) {
                    fputcsv($out, array_map(self::safe(...), self::row($location)), ',', '"', '');
                }
            });
            fclose($out);
        }, self::FILE_NAME, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return list<string>
     */
    public static function row(PartnerLocation $location): array
    {
        return [
            $location->name,
            $location->address,
            NigerianStates::name($location->state),
            (string) $location->lga,
            (string) $location->brand?->name,
            phone_display($location->phone_e164),
            (string) $location->lat,
            (string) $location->lng,
            HoursText::format($location->hours),
            (string) $location->external_ref,
            $location->status->label(),
        ];
    }

    /**
     * The cell with an apostrophe in front when a spreadsheet would read it as a formula.
     */
    public static function safe(string $cell): string
    {
        return $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$cell : $cell;
    }
}
