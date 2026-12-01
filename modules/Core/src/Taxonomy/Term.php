<?php

declare(strict_types=1);

namespace Modules\Core\Taxonomy;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Core\Database\Factories\TermFactory;

/**
 * One term of a taxonomy (S4.01, ADR-037), such as the partner category
 * "pharmacy". Names are per locale. Read lists through Terms; default terms
 * are added by SyncTerms from the manifests and never changed by it.
 *
 * @property int $id
 * @property string $ulid
 * @property string $taxonomy
 * @property string $slug
 * @property array<string, string> $name locale => text
 * @property int|null $parent_id
 * @property int $sort
 * @property string|null $icon
 * @property bool $active
 * @property array<string, mixed> $meta
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[UseFactory(TermFactory::class)]
final class Term extends Model
{
    /** @use HasFactory<TermFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'sort' => 0,
        'active' => true,
        'meta' => '{}',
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
     * The name in the locale (default: the current one), else English, else the slug.
     */
    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $name = $this->name;

        return ($name[$locale] ?? null) ?: (($name['en'] ?? null) ?: $this->slug);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => 'array',
            'meta' => 'array',
            'sort' => 'integer',
            'active' => 'boolean',
        ];
    }
}
