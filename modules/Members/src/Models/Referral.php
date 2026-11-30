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
use Modules\Members\Database\Factories\ReferralFactory;
use Modules\Members\Enums\ReferralStatus;
use Modules\Members\Enums\ReferralVoid;
use Modules\Orgs\Scopes\OrgScope;

/**
 * One referred person (MEM-07, S3.19): who referred them and the reward recorded
 * for each side when they joined. No organisation_id: read through the referrer.
 * Rewards are not money until M6 posts them (reward_tx_id, status rewarded).
 *
 * @property int $id
 * @property string $ulid
 * @property int $referrer_member_id
 * @property int $referred_user_id
 * @property ReferralStatus $status
 * @property ReferralVoid|null $void_reason
 * @property int $reward_kobo
 * @property int|null $reward_tx_id
 * @property \Carbon\CarbonImmutable|null $confirmed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Member|null $referrer
 * @property-read User|null $referred
 */
#[UseFactory(ReferralFactory::class)]
final class Referral extends Model
{
    /** @use HasFactory<ReferralFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'joined',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'referrer_member_id')->withoutGlobalScope(OrgScope::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function referred(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReferralStatus::class,
            'void_reason' => ReferralVoid::class,
            'reward_kobo' => 'integer',
            'reward_tx_id' => 'integer',
            'confirmed_at' => 'immutable_datetime',
        ];
    }
}
