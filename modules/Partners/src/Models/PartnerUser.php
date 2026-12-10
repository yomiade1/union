<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Partners\Concerns\BelongsToPartner;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Scopes\PartnerScope;
use Spatie\Permission\Models\Role;

/**
 * A person of a partner, with one partner role (ADR-038). The role is a spatie
 * role with context partner, held here and never in model_has_roles, so it
 * never counts on the platform or in a union. Written only by AddPartnerUser
 * (and later team actions) with forceFill: nothing is mass assignable. Read
 * permissions through PartnerAccess.
 *
 * @property int $id
 * @property int $partner_id
 * @property int $user_id
 * @property int $role_id
 * @property PartnerUserStatus $status
 * @property bool $all_locations
 * @property int|null $invited_by_user_id
 * @property string|null $phone_e164
 * @property string|null $phone_hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Partner|null $partner
 * @property-read User|null $user
 * @property-read Role|null $role
 */
final class PartnerUser extends Model
{
    use BelongsToPartner;

    protected $table = 'partner_user';

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'active',
        'all_locations' => true,
    ];

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class)->withoutGlobalScope(PartnerScope::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The shops the person works at when all_locations is false (S5.08).
     *
     * @return BelongsToMany<PartnerLocation, $this>
     */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(PartnerLocation::class, 'partner_user_locations', 'partner_user_id', 'location_id')
            ->withoutGlobalScope(PartnerScope::class);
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
            'status' => PartnerUserStatus::class,
            'all_locations' => 'boolean',
        ];
    }
}
