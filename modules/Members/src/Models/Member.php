<?php

declare(strict_types=1);

namespace Modules\Members\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Members\Database\Factories\MemberFactory;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationMethod;
use Modules\Orgs\Concerns\BelongsToOrganisation;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Scopes\OrgScope;

/**
 * One person's membership of a union (MEM-02, ADR-030). `organisation_id` is the
 * branch (or the union when it has no branches); `union_id` is its union. The
 * member and card numbers are issued once by IssueMemberNumbers and never rebuilt.
 * Actions write with forceFill: nothing is mass assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property int $organisation_id
 * @property int $union_id
 * @property string|null $member_no
 * @property string|null $card_no
 * @property string|null $staff_no
 * @property string|null $staff_no_hash
 * @property string|null $surname
 * @property MemberStatus $status
 * @property \Carbon\CarbonImmutable|null $verified_at
 * @property VerificationMethod|null $verified_method
 * @property int|null $verified_by_user_id
 * @property \Carbon\CarbonImmutable|null $recheck_due_at
 * @property array<string, mixed> $meta
 * @property string|null $referral_code
 * @property int|null $referred_by_member_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read Organisation|null $organisation
 * @property-read Organisation|null $union
 */
#[UseFactory(MemberFactory::class)]
final class Member extends Model
{
    use BelongsToOrganisation;

    /** @use HasFactory<MemberFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pending',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class)->withoutGlobalScope(OrgScope::class);
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function union(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'union_id')->withoutGlobalScope(OrgScope::class);
    }

    /**
     * Verified, or retired while the union lets retired members keep access.
     */
    public function isConfirmed(): bool
    {
        return match ($this->status) {
            MemberStatus::Verified => true,
            MemberStatus::Retired => self::retiredAccess($this->organisation),
            default => false,
        };
    }

    public static function retiredAccess(?Organisation $organisation): bool
    {
        return setting('members.retired_access', $organisation) !== false;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'staff_no' => 'encrypted',
            'status' => MemberStatus::class,
            'verified_method' => VerificationMethod::class,
            'verified_at' => 'immutable_datetime',
            'recheck_due_at' => 'immutable_datetime',
            'meta' => 'array',
        ];
    }
}
