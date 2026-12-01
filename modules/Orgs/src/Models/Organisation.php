<?php

declare(strict_types=1);

namespace Modules\Orgs\Models;

use App\Support\Settings\LabelledScope;
use App\Support\Settings\ScopeAuthorisation;
use App\Support\Settings\SettingScope;
use Filament\Models\Contracts\HasCurrentTenantLabel;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Orgs\Concerns\BelongsToOrganisation;
use Modules\Orgs\Database\Factories\OrganisationFactory;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Scopes\OrgScope;
use Modules\Orgs\Support\OrgAccess;

/**
 * A federation, union, council or branch (ORG-01, docs/DATA-MODEL.md). `path`
 * holds the ancestor ids and its own (`/3/12/40/`) and never changes: the parent
 * is fixed at creation (ADR-027). Unions, councils and branches are setting
 * levels; the platform is PlatformScope, not a row. OrgScope applies to the
 * table itself (column `id`); lookups of ancestors ignore it, since a branch's
 * union is outside the branch's tree.
 *
 * @property int $id
 * @property string $ulid
 * @property int|null $parent_id
 * @property string $path
 * @property int $depth
 * @property OrganisationType $type
 * @property string $name
 * @property string|null $short_name
 * @property string $slug
 * @property string|null $state
 * @property string|null $lga
 * @property OrganisationStatus $status
 * @property int|null $revenue_share_bps
 * @property string|null $agreement_version
 * @property Carbon|null $agreement_accepted_at
 * @property int|null $agreement_accepted_by
 * @property string|null $agreement_signed_name
 * @property array<string, mixed> $meta
 * @property-read Organisation|null $parent
 */
#[UseFactory(OrganisationFactory::class)]
final class Organisation extends Model implements HasCurrentTenantLabel, HasName, LabelledScope, ScopeAuthorisation, SettingScope
{
    use BelongsToOrganisation;

    /** @use HasFactory<OrganisationFactory> */
    use HasFactory;

    use HasUlids;
    use SoftDeletes;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'onboarding',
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

    public static function orgScopeColumn(): string
    {
        return 'id';
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withoutGlobalScope(OrgScope::class);
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<OrgUser, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrgUser::class);
    }

    /**
     * Ids of every ancestor, top first, from the path.
     *
     * @return list<int>
     */
    public function ancestorIds(): array
    {
        $ids = array_map(intval(...), array_values(array_filter(explode('/', $this->path), fn (string $part): bool => $part !== '')));
        array_pop($ids);

        return $ids;
    }

    /**
     * The organisation and everything under it.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withinTree(Builder $query, self $root): void
    {
        $query->where('path', 'like', self::escapeLike($root->path).'%');
    }

    /**
     * Itself for a union, else the nearest union above it (null above any union).
     */
    public function union(): ?self
    {
        if ($this->type === OrganisationType::Union) {
            return $this;
        }

        return self::unscoped()->whereKey($this->ancestorIds())->where('type', OrganisationType::Union)
            ->orderByDesc('depth')->first();
    }

    /**
     * False when it or any organisation above it is suspended.
     */
    public function isUsable(): bool
    {
        if ($this->status === OrganisationStatus::Suspended) {
            return false;
        }

        return ! self::unscoped()->whereKey($this->ancestorIds())->where('status', OrganisationStatus::Suspended)->exists();
    }

    /**
     * Names are unique under one parent (and among top-level organisations), deleted ones included.
     */
    public static function nameTaken(string $name, ?int $parentId, ?int $except = null): bool
    {
        return self::unscoped()->withTrashed()
            ->where('name', $name)
            ->when($parentId === null, fn (Builder $q) => $q->whereNull('parent_id'), fn (Builder $q) => $q->where('parent_id', $parentId))
            ->when($except !== null, fn (Builder $q) => $q->whereKeyNot($except))
            ->exists();
    }

    /**
     * Without OrgScope: for the tree's own bookkeeping (ancestors, unique names and slugs).
     *
     * @return Builder<self>
     */
    public static function unscoped(): Builder
    {
        return self::query()->withoutGlobalScope(OrgScope::class);
    }

    /**
     * Settings at this organisation: the definition's permission held here or above (OrgAccess).
     */
    public function userMay(User $user, string $permission): bool
    {
        return OrgAccess::allows($user, $permission, $this);
    }

    public function settingScopeType(): string
    {
        return $this->type->value;
    }

    public function settingScopeId(): int
    {
        return $this->id;
    }

    /**
     * The parent, loaded on demand even when this row came from a list of several
     * (strict mode refuses lazy loading there): settings walk up from any row.
     */
    public function settingParent(): ?SettingScope
    {
        if (! $this->relationLoaded('parent')) {
            $this->setRelation('parent', $this->parent_id === null ? null : $this->parent()->first());
        }

        return $this->parent;
    }

    public function settingScopeLabel(): string
    {
        return $this->name;
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    /**
     * The small line above the name in the union portal's organisation switcher.
     */
    public function getCurrentTenantLabel(): string
    {
        return $this->type->label();
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OrganisationType::class,
            'status' => OrganisationStatus::class,
            'depth' => 'integer',
            'revenue_share_bps' => 'integer',
            'agreement_accepted_at' => 'datetime',
            'meta' => 'array',
        ];
    }
}
