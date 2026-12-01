<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Partners\Concerns\BelongsToPartner;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Scopes\PartnerScope;

/**
 * A partner's state on one requirement key (S4.10, ADR-039). Made and kept in
 * step with the requirement sets by SyncPartnerRequirements; `status` is
 * written by SetRequirementStatus. `value` is encrypted. Nothing is mass
 * assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property int $partner_id
 * @property string $requirement_key
 * @property int|null $requirement_id
 * @property RequirementStatus $status
 * @property array<string, mixed>|null $value
 * @property int|null $media_id
 * @property int|null $check_id
 * @property bool $fallback
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $due_at
 * @property string|null $note
 * @property int|null $completed_by_user_id
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $early_review_at
 * @property int|null $reminded_days
 * @property bool $applies
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Partner|null $partner
 */
final class PartnerRequirement extends Model
{
    use BelongsToPartner;
    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'missing',
        'fallback' => false,
        'applies' => true,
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
            'status' => RequirementStatus::class,
            'value' => 'encrypted:array',
            'fallback' => 'boolean',
            'expires_at' => 'immutable_date',
            'due_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'early_review_at' => 'immutable_datetime',
            'reminded_days' => 'integer',
            'applies' => 'boolean',
        ];
    }
}
