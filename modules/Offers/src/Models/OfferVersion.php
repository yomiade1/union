<?php

declare(strict_types=1);

namespace Modules\Offers\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Offers\Database\Factories\OfferVersionFactory;
use Modules\Partners\Concerns\BelongsToPartner;

/**
 * One version of a deal's member-facing columns (S5.10; written from S5.14):
 * `current`, `pending` (waiting for review or its notice date), `applied` or
 * `declined`; `change` says whether it is better, worse, needs review or
 * neither for members (S5.23).
 *
 * @property int $id
 * @property int $offer_id
 * @property int $partner_id
 * @property int $version
 * @property array<string, mixed> $snapshot
 * @property string $status
 * @property string|null $change
 * @property Carbon|null $applies_at
 * @property int|null $created_by
 * @property int|null $decided_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Offer|null $offer
 */
final class OfferVersion extends Model
{
    use BelongsToPartner;

    /** @use HasFactory<OfferVersionFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [];

    /**
     * @return BelongsTo<Offer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class)->withoutGlobalScopes();
    }

    protected static function newFactory(): OfferVersionFactory
    {
        return OfferVersionFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'version' => 'integer',
            'applies_at' => 'datetime',
        ];
    }
}
