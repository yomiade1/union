<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Partners\Database\Factories\RequirementSetFactory;

/**
 * A set of requirements that applies to partners by type, tier, category and
 * state (S4.08, ADR-039). Platform data: not partner-owned. Written only by
 * SaveRequirementSet (and the default sets migration); nothing is mass
 * assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string|null $description
 * @property array{types: list<string>, tiers: list<string>, categories: list<string>, states: list<string>} $applies_to
 * @property int $priority
 * @property int $version
 * @property bool $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[UseFactory(RequirementSetFactory::class)]
final class RequirementSet extends Model
{
    /** @use HasFactory<RequirementSetFactory> */
    use HasFactory;

    use HasUlids;

    /** The lists of applies_to, each empty for any. */
    public const array APPLIES_TO = ['types', 'tiers', 'categories', 'states'];

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'applies_to' => '{"types":[],"tiers":[],"categories":[],"states":[]}',
        'priority' => 100,
        'version' => 1,
        'active' => true,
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
     * @return HasMany<Requirement, $this>
     */
    public function requirements(): HasMany
    {
        return $this->hasMany(Requirement::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * @return HasMany<ReviewItem, $this>
     */
    public function reviewItems(): HasMany
    {
        return $this->hasMany(ReviewItem::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * @return HasMany<RequirementSetRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(RequirementSetRevision::class)->orderBy('version');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'applies_to' => 'array',
            'priority' => 'integer',
            'version' => 'integer',
            'active' => 'boolean',
        ];
    }
}
