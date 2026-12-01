<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Modules\Core\Media\Media;
use Modules\Core\Tabular\TableFormat;
use Modules\Partners\Concerns\BelongsToPartner;
use Modules\Partners\Enums\LocationImportStatus;
use Modules\Partners\Locations\LocationMapping;

/**
 * A bulk location import (S4.21, PTR-04): the uploaded file (private media,
 * kept 24 hours), the column mapping once chosen, and what saving did.
 * Written only by UploadLocationImport, MapLocationImport,
 * SaveLocationImport and DiscardLocationImport.
 *
 * @property int $id
 * @property string $ulid
 * @property int $partner_id
 * @property int|null $media_id
 * @property TableFormat $format
 * @property bool $has_header
 * @property array<string, int|null>|null $mapping
 * @property LocationImportStatus $status
 * @property int $row_count
 * @property int $created_count
 * @property int $updated_count
 * @property int $skipped_count
 * @property int|null $created_by_user_id
 * @property Carbon|null $saved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Media|null $media
 */
final class LocationImport extends Model
{
    use BelongsToPartner;
    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'uploaded',
        'has_header' => true,
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * The saved mapping, or null before the columns are chosen (or when it no longer reads).
     */
    public function locationMapping(): ?LocationMapping
    {
        if ($this->mapping === null) {
            return null;
        }

        try {
            return LocationMapping::fromArray($this->mapping);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'format' => TableFormat::class,
            'has_header' => 'boolean',
            'mapping' => 'array',
            'status' => LocationImportStatus::class,
            'row_count' => 'integer',
            'created_count' => 'integer',
            'updated_count' => 'integer',
            'skipped_count' => 'integer',
            'saved_at' => 'datetime',
        ];
    }
}
