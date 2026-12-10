<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A requirement set as it was after one change (S4.08): {set: {...},
 * requirements: [...]} with the unretired requirements. Written only by
 * RecordSetRevision; never changed.
 *
 * @property int $id
 * @property int $requirement_set_id
 * @property int $version
 * @property array{set: array<string, mixed>, requirements: list<array<string, mixed>>, review_items?: list<array<string, mixed>>} $snapshot
 * @property int|null $changed_by
 * @property Carbon|null $created_at
 */
final class RequirementSetRevision extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [];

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
            'version' => 'integer',
            'snapshot' => 'array',
        ];
    }
}
