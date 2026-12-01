<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Partners\Checks\CheckStatus;
use Modules\Partners\Concerns\BelongsToPartner;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Scopes\PartnerScope;

/**
 * One identity check run for a partner (S4.14, ADR-040), written only by
 * RunCheck. `input_hash` is a keyed hash of the type and number (never the
 * number); `result` is the normalised answer, encrypted (a NIN keeps only
 * `found`). Nothing is mass assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property int $partner_id
 * @property string $driver
 * @property CheckType $type
 * @property string $input_hash
 * @property CheckStatus $status
 * @property string|null $error
 * @property array<string, mixed>|null $result
 * @property int|null $name_score
 * @property string|null $provider_ref
 * @property int $cost_kobo
 * @property int|null $requested_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Partner|null $partner
 */
final class PartnerCheck extends Model
{
    use BelongsToPartner;
    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'cost_kobo' => 0,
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
        return $this->belongsTo(Partner::class)->withoutGlobalScope(PartnerScope::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CheckType::class,
            'status' => CheckStatus::class,
            'result' => 'encrypted:array',
            'name_score' => 'integer',
            'cost_kobo' => 'integer',
        ];
    }
}
