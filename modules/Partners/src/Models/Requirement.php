<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Partners\Database\Factories\RequirementFactory;
use Modules\Partners\Enums\RequirementGroup;
use Modules\Partners\Enums\RequirementType;

/**
 * One requirement of a set (S4.08, ADR-039). Label and why are locale => text;
 * empty means the lang lines partners.requirements.defaults.{key}.label|why.
 * `rules` has the shape RequirementRules checks for the type. Written only by
 * SaveRequirement and RetireRequirement; nothing is mass assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property int $requirement_set_id
 * @property string $key
 * @property RequirementGroup $group
 * @property RequirementType $type
 * @property array<string, string> $label
 * @property array<string, string> $why
 * @property int $minutes
 * @property bool $blocking
 * @property bool $waivable
 * @property bool $auto_pass
 * @property bool $expires
 * @property string|null $help_key
 * @property array<string, mixed> $rules
 * @property int $sort
 * @property Carbon|null $retired_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read RequirementSet|null $set
 */
#[UseFactory(RequirementFactory::class)]
final class Requirement extends Model
{
    /** @use HasFactory<RequirementFactory> */
    use HasFactory;

    use HasUlids;

    /** What a key looks like (also checked by the database). */
    public const string KEY_PATTERN = '/^[a-z][a-z0-9_]*$/';

    public const int KEY_MAX = 60;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'label' => '{}',
        'why' => '{}',
        'rules' => '{}',
        'minutes' => 2,
        'blocking' => true,
        'waivable' => false,
        'auto_pass' => false,
        'expires' => false,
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
            'group' => RequirementGroup::class,
            'type' => RequirementType::class,
            'label' => 'array',
            'why' => 'array',
            'rules' => 'array',
            'minutes' => 'integer',
            'blocking' => 'boolean',
            'waivable' => 'boolean',
            'auto_pass' => 'boolean',
            'expires' => 'boolean',
            'sort' => 'integer',
            'retired_at' => 'datetime',
        ];
    }
}
