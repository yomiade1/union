<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Media\Media;
use Modules\Partners\Concerns\BelongsToPartner;
use Modules\Partners\Database\Factories\PartnerBrandFactory;

/**
 * One of a partner's brands (PTR-04, ADR-037). Exactly one may be primary.
 * category_term_ids holds partner_category term ids, checked by the action
 * that writes them.
 *
 * @property int $id
 * @property string $ulid
 * @property int $partner_id
 * @property string $name
 * @property string $slug
 * @property int|null $logo_media_id
 * @property array<string, string> $description locale => text
 * @property list<int> $category_term_ids
 * @property bool $is_primary
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Partner|null $partner
 * @property-read Media|null $logo
 */
#[UseFactory(PartnerBrandFactory::class)]
final class PartnerBrand extends Model
{
    use BelongsToPartner;

    /** @use HasFactory<PartnerBrandFactory> */
    use HasFactory;

    use HasUlids;

    /** Characters allowed in each locale's description. */
    public const int DESCRIPTION_MAX = 500;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'description' => '{}',
        'category_term_ids' => '[]',
        'is_primary' => false,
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
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * The logo (S4.18): a public media row with 256 and 128 px variants.
     *
     * @return BelongsTo<Media, $this>
     */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'logo_media_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'description' => 'array',
            'category_term_ids' => 'array',
            'is_primary' => 'boolean',
        ];
    }
}
