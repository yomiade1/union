<?php

declare(strict_types=1);

namespace Modules\Partners\Locations;

use Generator;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Modules\Core\Media\Media;
use Modules\Core\Tabular\UnreadableTable;
use Modules\Partners\Enums\LocationRowOutcome;
use Modules\Partners\Models\LocationImport;
use Modules\Partners\Models\Partner;
use Modules\Partners\Scopes\PartnerScope;

/**
 * What saving a mapped location import would do (S4.21): every row of the
 * file checked in one pass (LocationRowValidator), with a row skipped as
 * already listed when an earlier row to be saved has the same name and
 * address or the same reference. The preview page shows the totals and the
 * first SHOW rows; SaveLocationImport walks the same rows with each().
 */
final readonly class LocationPreview
{
    public const int SHOW = 100;

    /**
     * @param  array{new: int, update: int, duplicate: int, problem: int}  $totals
     * @param  array<int, LocationRowResult>  $rows  the first rows, by row number in the file
     */
    public function __construct(public array $totals, public int $total, public array $rows) {}

    /**
     * @throws UnreadableTable when the file is gone or cannot be read
     * @throws LogicException when the import has no mapping
     */
    public static function build(LocationImport $import, int $show = self::SHOW): self
    {
        $totals = ['new' => 0, 'update' => 0, 'duplicate' => 0, 'problem' => 0];
        $rows = [];
        $total = 0;
        foreach (self::each($import) as $number => $result) {
            $totals[$result->outcome->value]++;
            $total++;
            if (count($rows) < $show) {
                $rows[$number] = $result;
            }
        }

        return new self($totals, $total, $rows);
    }

    /**
     * Every data row of the file, checked, by row number.
     *
     * @return Generator<int, LocationRowResult>
     *
     * @throws UnreadableTable
     * @throws LogicException
     */
    public static function each(LocationImport $import): Generator
    {
        $mapping = $import->locationMapping() ?? throw new LogicException('The import has no column mapping.');
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($import->partner_id);
        $media = $import->media;
        if (! $media instanceof Media || $media->expires_at?->isPast() === true) {
            throw new UnreadableTable('The import file is gone.');
        }

        $validator = new LocationRowValidator;
        $keys = [];
        $refs = [];
        $header = $import->has_header;
        foreach ($import->format->reader()->rows(Storage::disk($media->disk)->path($media->path)) as $number => $cells) {
            if ($header) {
                $header = false;

                continue;
            }

            $result = $validator->check($cells, $mapping, $partner);
            if ($result->outcome->saves()) {
                if (isset($keys[(string) $result->addressKey]) || ($result->reference !== null && isset($refs[$result->reference]))) {
                    $result = $result->asDuplicate();
                } else {
                    $keys[(string) $result->addressKey] = true;
                    if ($result->reference !== null) {
                        $refs[$result->reference] = true;
                    }
                }
            }

            yield $number => $result;
        }
    }

    /**
     * How many rows saving adds or updates.
     */
    public function saving(): int
    {
        return $this->totals[LocationRowOutcome::New->value] + $this->totals[LocationRowOutcome::Update->value];
    }
}
