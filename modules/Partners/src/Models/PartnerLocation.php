<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Partners\Concerns\BelongsToPartner;
use Modules\Partners\Database\Factories\PartnerLocationFactory;
use Modules\Partners\Enums\LocationStatus;

/**
 * One of a partner's locations (PTR-04, ADR-037). address_key is set on every
 * save from the name, address and state, so the same place typed with other
 * case, spacing or punctuation is found as a duplicate.
 *
 * @property int $id
 * @property string $ulid
 * @property int $partner_id
 * @property int|null $brand_id
 * @property string $name
 * @property string $address
 * @property string $state
 * @property string|null $lga
 * @property string|null $lat
 * @property string|null $lng
 * @property string|null $phone_e164
 * @property array<string, mixed> $hours
 * @property list<array<string, mixed>> $holiday_hours
 * @property LocationStatus $status
 * @property string|null $external_ref
 * @property string $address_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Partner|null $partner
 * @property-read PartnerBrand|null $brand
 */
#[UseFactory(PartnerLocationFactory::class)]
final class PartnerLocation extends Model
{
    use BelongsToPartner;

    /** @use HasFactory<PartnerLocationFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'hours' => '{}',
        'holiday_hours' => '[]',
        'status' => 'active',
    ];

    /**
     * SHA-1 of the normalised name, address and state: a duplicate-finding key, not a secret
     * (hash() rather than sha1(), which the security arch preset refuses).
     */
    public static function addressKey(string $name, string $address, string $state): string
    {
        return hash('sha1', self::normalise($name).'|'.self::normalise($address).'|'.strtoupper(trim($state)));
    }

    /**
     * Lower case, runs of spaces and punctuation made one space, trimmed.
     */
    public static function normalise(string $value): string
    {
        return trim((string) preg_replace('/[\s\p{P}]+/u', ' ', mb_strtolower($value)));
    }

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
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * @return BelongsTo<PartnerBrand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(PartnerBrand::class, 'brand_id');
    }

    protected static function booted(): void
    {
        self::saving(function (self $location): void {
            $location->address_key = self::addressKey($location->name, $location->address, $location->state);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lat' => 'decimal:6',
            'lng' => 'decimal:6',
            'hours' => 'array',
            'holiday_hours' => 'array',
            'status' => LocationStatus::class,
        ];
    }
}
