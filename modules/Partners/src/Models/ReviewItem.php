<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Partners\Database\Factories\ReviewItemFactory;

/**
 * One thing reviewers check for partners a requirement set matches (S5.01,
 * ADR-046). Labels and help per locale (`en` required). Platform data, written
 * by SaveReviewItem and RetireReviewItem; nothing is mass assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property int $requirement_set_id
 * @property string $key
 * @property array<string, string> $label
 * @property array<string, string> $help
 * @property int $sort
 * @property CarbonImmutable|null $retired_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read RequirementSet|null $set
 */
#[UseFactory(ReviewItemFactory::class)]
final class ReviewItem extends Model
{
    /** @use HasFactory<ReviewItemFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'help' => '{}',
        'sort' => 0,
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
     * @return BelongsTo<RequirementSet, $this>
     */
    public function set(): BelongsTo
    {
        return $this->belongsTo(RequirementSet::class, 'requirement_set_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'label' => 'array',
            'help' => 'array',
            'sort' => 'integer',
            'retired_at' => 'immutable_datetime',
        ];
    }
}
