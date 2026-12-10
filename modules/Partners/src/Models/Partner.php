<?php

declare(strict_types=1);

namespace Modules\Partners\Models;

use Carbon\CarbonImmutable;
use Filament\Models\Contracts\HasCurrentTenantLabel;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Core\Taxonomy\Term;
use Modules\Partners\Concerns\BelongsToPartner;
use Modules\Partners\Database\Factories\PartnerFactory;
use Modules\Partners\Enums\BankAccountStatus;
use Modules\Partners\Enums\CacType;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\PartnerTier;

/**
 * A business that offers deals (PTR-01, ADR-037). Its type and category are
 * taxonomy terms; its tax number is encrypted with a keyed hash beside it
 * (TaxNumber). Scoped on its own id in the partner portal. Actions write with
 * forceFill: nothing is mass assignable.
 *
 * @property int $id
 * @property string $ulid
 * @property string $trading_name
 * @property string|null $legal_name
 * @property int $type_term_id
 * @property int $category_term_id
 * @property string $state
 * @property int $locations_estimate
 * @property PartnerStatus $status
 * @property PartnerTier $tier
 * @property string|null $cac_no
 * @property CacType|null $cac_type
 * @property CarbonImmutable|null $cac_registered_on
 * @property string|null $registered_address
 * @property string|null $tin
 * @property string|null $tin_hash
 * @property string|null $website
 * @property string|null $owner_name
 * @property string|null $owner_role
 * @property string $contact_name
 * @property string $contact_email
 * @property string $contact_phone_e164
 * @property string $contact_phone_hash
 * @property CarbonImmutable|null $contact_phone_confirmed_at
 * @property list<array{flag: string, at: string, detail: array<string, mixed>}> $flags
 * @property int|null $health_score
 * @property string|null $health_band
 * @property int|null $account_manager_id
 * @property array<string, mixed>|null $commission_model
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $review_due_at
 * @property CarbonImmutable|null $went_live_at
 * @property bool $assisted
 * @property int|null $created_by_user_id
 * @property CarbonImmutable|null $handed_over_at
 * @property CarbonImmutable|null $reapply_after
 * @property array<string, mixed> $meta
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Term|null $type
 * @property-read Term|null $category
 * @property-read PartnerBrand|null $primaryBrand
 * @property-read BankAccount|null $bankAccount
 */
#[UseFactory(PartnerFactory::class)]
final class Partner extends Model implements HasCurrentTenantLabel, HasName
{
    use BelongsToPartner;

    /** @use HasFactory<PartnerFactory> */
    use HasFactory;

    use HasUlids;
    use SoftDeletes;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'draft',
        'tier' => 'standard',
        'locations_estimate' => 1,
        'flags' => '[]',
        'assisted' => false,
        'meta' => '{}',
    ];

    /**
     * A partner is scoped on its own id.
     */
    public static function partnerScopeColumn(): string
    {
        return 'id';
    }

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
     * @return BelongsTo<Term, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(Term::class, 'type_term_id');
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Term::class, 'category_term_id');
    }

    /**
     * @return HasMany<PartnerBrand, $this>
     */
    public function brands(): HasMany
    {
        return $this->hasMany(PartnerBrand::class);
    }

    /**
     * @return HasOne<PartnerBrand, $this>
     */
    public function primaryBrand(): HasOne
    {
        return $this->hasOne(PartnerBrand::class)->where('is_primary', true);
    }

    /**
     * @return HasMany<PartnerLocation, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(PartnerLocation::class);
    }

    /**
     * The current bank account (pending, verified or review), if any (S4.17, ADR-043).
     *
     * @return MorphOne<BankAccount, $this>
     */
    public function bankAccount(): MorphOne
    {
        return $this->morphOne(BankAccount::class, 'owner')->whereIn('status', BankAccountStatus::CURRENT);
    }

    public function hasFlag(PartnerFlag $flag): bool
    {
        foreach ($this->flags as $item) {
            if ($item['flag'] === $flag->value) {
                return true;
            }
        }

        return false;
    }

    /**
     * The partner may change its own details: draft, or changes requested.
     */
    public function isEditable(): bool
    {
        return in_array($this->status, [PartnerStatus::Draft, PartnerStatus::ChangesRequested], true);
    }

    /**
     * The name in the partner portal's tenant menu.
     */
    public function getFilamentName(): string
    {
        return $this->trading_name;
    }

    public function getCurrentTenantLabel(): string
    {
        return __('partners.portal.tenant_label');
    }

    public function isLive(): bool
    {
        return in_array($this->status, [PartnerStatus::Live, PartnerStatus::Paused], true);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PartnerStatus::class,
            'tier' => PartnerTier::class,
            'cac_type' => CacType::class,
            'cac_registered_on' => 'immutable_date',
            'tin' => 'encrypted',
            'locations_estimate' => 'integer',
            'flags' => 'array',
            'health_score' => 'integer',
            'commission_model' => 'array',
            'contact_phone_confirmed_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'review_due_at' => 'immutable_datetime',
            'went_live_at' => 'immutable_datetime',
            'handed_over_at' => 'immutable_datetime',
            'reapply_after' => 'immutable_date',
            'assisted' => 'boolean',
            'meta' => 'array',
        ];
    }
}
