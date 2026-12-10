<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Partners\Concerns\BelongsToPartner;
use Modules\Partners\Data\ChangeItem;
use Modules\Partners\Scopes\PartnerScope;

/**
 * A task or business field a reviewer asked the partner to change (S5.06,
 * PTR-07): `target` task or field, `key` the requirement key or PartnerField
 * value, the note the partner sees, and resolved_at once the partner changed
 * it (ResolveReviewRequests). Written with forceFill by RequestChanges.
 *
 * @property int $id
 * @property string $ulid
 * @property int $partner_review_id
 * @property int $partner_id
 * @property string $target
 * @property string $key
 * @property string $note
 * @property CarbonImmutable|null $resolved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PartnerReview|null $review
 */
final class ReviewRequest extends Model
{
    use BelongsToPartner;
    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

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
     * @return BelongsTo<PartnerReview, $this>
     */
    public function review(): BelongsTo
    {
        return $this->belongsTo(PartnerReview::class, 'partner_review_id')->withoutGlobalScope(PartnerScope::class);
    }

    public function isTask(): bool
    {
        return $this->target === ChangeItem::TASK;
    }

    /**
     * The open requests of a partner, oldest first, whatever the current tenant.
     *
     * @return Builder<self>
     */
    public static function openFor(Partner $partner): Builder
    {
        return self::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $partner->id)->whereNull('resolved_at')->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
