<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Partners\Concerns\BelongsToPartner;
use Modules\Partners\Enums\AccessRequestStatus;
use Modules\Partners\Scopes\PartnerScope;
use Spatie\Permission\Models\Role;

/**
 * Someone asking a partner's owners to add them to the team (S4.07). Made by
 * RequestPartnerAccess; decided by ApprovePartnerAccess or DeclinePartnerAccess.
 * A pending request older than partners.access_requests.expire_days is expired:
 * it is shown, but can no longer be decided. Nothing is mass assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property int $partner_id
 * @property string $name
 * @property string $email
 * @property string $email_hash
 * @property AccessRequestStatus $status
 * @property int|null $decided_by_user_id
 * @property Carbon|null $decided_at
 * @property int|null $role_id
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Partner|null $partner
 * @property-read Role|null $role
 */
final class PartnerAccessRequest extends Model
{
    use BelongsToPartner;
    use HasUlids;

    /** The Hasher purpose of email_hash. */
    public const string EMAIL_PURPOSE = 'partner_access_email';

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pending',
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
     * Requests made before this moment have expired.
     */
    public static function expiredBefore(): Carbon
    {
        return Carbon::now()->subDays((int) setting('partners.access_requests.expire_days'));
    }

    /**
     * Pending and not expired.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', AccessRequestStatus::Pending->value)->where('created_at', '>=', self::expiredBefore());
    }

    public function isExpired(): bool
    {
        return $this->status === AccessRequestStatus::Pending
            && ($this->created_at === null || $this->created_at->lt(self::expiredBefore()));
    }

    public function isOpen(): bool
    {
        return $this->status === AccessRequestStatus::Pending && ! $this->isExpired();
    }

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class)->withoutGlobalScope(PartnerScope::class);
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'status' => AccessRequestStatus::class,
            'decided_at' => 'datetime',
        ];
    }
}
