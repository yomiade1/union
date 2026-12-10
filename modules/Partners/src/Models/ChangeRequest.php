<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Partners\Concerns\BelongsToPartner;
use Modules\Partners\Enums\ChangeRequestStatus;
use Modules\Partners\Scopes\PartnerScope;

/**
 * A change a live partner asked for that waits for staff (S5.07, PARTNERS §11,
 * ADR-047). The subject is the partner (business fields) or one of its
 * locations (a location in a new state). `fields` holds {field: {before,
 * after}} encrypted; field names are ChangeRules::FIELDS, or `state` for a
 * location. Written with forceFill by OpenChangeRequest.
 *
 * @property int $id
 * @property string $ulid
 * @property int $partner_id
 * @property string $subject_type
 * @property int $subject_id
 * @property array<string, array{before: string|null, after: string|null}> $fields
 * @property ChangeRequestStatus $status
 * @property int|null $requested_by
 * @property int|null $reviewer_id
 * @property CarbonImmutable|null $decided_at
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Partner|null $partner
 * @property-read User|null $requester
 * @property-read User|null $reviewer
 */
final class ChangeRequest extends Model
{
    use BelongsToPartner;
    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pending',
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
        return $this->belongsTo(Partner::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function isLocation(): bool
    {
        return $this->subject_type === (new PartnerLocation)->getMorphClass();
    }

    /**
     * The location a location request is about, whatever the current tenant.
     */
    public function location(): ?PartnerLocation
    {
        return $this->isLocation()
            ? PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)->whereKey($this->subject_id)->first()
            : null;
    }

    /**
     * The pending request of a subject, whatever the current tenant.
     */
    public static function pendingFor(Model $subject): ?self
    {
        return self::query()->withoutGlobalScope(PartnerScope::class)
            ->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())
            ->where('status', ChangeRequestStatus::Pending->value)->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fields' => 'encrypted:array',
            'status' => ChangeRequestStatus::class,
            'decided_at' => 'immutable_datetime',
        ];
    }
}
