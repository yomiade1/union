<?php

declare(strict_types=1);

namespace Modules\Members\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Members\Database\Factories\DependantFactory;
use Modules\Members\Enums\DependantRelation;
use Modules\Members\Enums\DependantRemoval;
use Modules\Members\Enums\DependantStatus;
use Modules\Orgs\Scopes\OrgScope;

/**
 * A family member a confirmed member added by phone (MEM-05, ADR-035). Holds the
 * phone's hash only. Not owned by an organisation: it belongs to the member, and
 * only that member (or the family user, through MemberAccess) ever reads it.
 * Actions write with forceFill: nothing is mass assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property int $member_id
 * @property int|null $user_id
 * @property string $name
 * @property string $phone_hash
 * @property DependantRelation $relation
 * @property DependantStatus $status
 * @property CarbonImmutable $invited_at
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $removed_at
 * @property DependantRemoval|null $removed_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Member|null $member
 * @property-read User|null $user
 */
#[UseFactory(DependantFactory::class)]
final class Dependant extends Model
{
    /** @use HasFactory<DependantFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'invited',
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
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class)->withoutGlobalScope(OrgScope::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isLive(): bool
    {
        return in_array($this->status, DependantStatus::live(), true);
    }

    /**
     * Invited or active rows.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function live(Builder $query): void
    {
        $query->whereIn('status', DependantStatus::live());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'relation' => DependantRelation::class,
            'status' => DependantStatus::class,
            'removed_reason' => DependantRemoval::class,
            'invited_at' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime',
            'removed_at' => 'immutable_datetime',
        ];
    }
}
