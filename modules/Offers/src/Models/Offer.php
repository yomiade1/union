<?php

declare(strict_types=1);

namespace Modules\Offers\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Modules\Core\Taxonomy\Term;
use Modules\Offers\Database\Factories\OfferFactory;
use Modules\Offers\Enums\DiscountType;
use Modules\Offers\Enums\OfferAudience;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Enums\OfferType;
use Modules\Offers\Support\SavingText;
use Modules\Partners\Concerns\BelongsToPartner;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Scopes\PartnerScope;

/**
 * A deal (S5.10, OFR-01 to OFR-03, ADR-044). Nothing is fillable: actions
 * write with forceFill. code_salt (random per deal, the base of rotating codes,
 * ADR-045) and static_code are encrypted. locations() gives the shops the deal
 * runs at now: every open location of the partner when all_locations, else the
 * chosen ones that are open; never pending or closed ones.
 *
 * @property int $id
 * @property string $ulid
 * @property int $partner_id
 * @property int|null $brand_id
 * @property OfferAudience $audience
 * @property OfferType $type
 * @property int $category_term_id
 * @property array<string, string> $title
 * @property array<string, string> $summary
 * @property array<string, string> $terms
 * @property array<string, string> $exclusions
 * @property DiscountType $discount_type
 * @property int|null $discount_bps
 * @property int|null $discount_kobo
 * @property int|null $max_discount_kobo
 * @property int|null $min_spend_kobo
 * @property int|null $normal_price_kobo
 * @property OfferStatus $status
 * @property string|null $review_note
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property array<string, mixed> $schedule
 * @property array<string, mixed> $limits
 * @property array{unions?: list<string>, branches?: list<string>, states?: list<string>} $targeting
 * @property bool $all_locations
 * @property int|null $estimate_spend_kobo
 * @property string $code_salt
 * @property string|null $static_code
 * @property string|null $link_url
 * @property CarbonImmutable|null $featured_until
 * @property int $version
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $went_live_at
 * @property CarbonImmutable|null $ended_at
 * @property int|null $approved_by
 * @property int|null $created_by
 * @property array<string, mixed> $meta
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Partner|null $partner
 * @property-read PartnerBrand|null $brand
 * @property-read Term|null $category
 */
final class Offer extends Model
{
    use BelongsToPartner;

    /** @use HasFactory<OfferFactory> */
    use HasFactory;

    use HasUlids;
    use SoftDeletes;

    /** @var list<string> */
    protected $fillable = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'audience' => 'members',
        'status' => 'draft',
        'summary' => '{}',
        'terms' => '{}',
        'exclusions' => '{}',
        'schedule' => '{}',
        'limits' => '{}',
        'targeting' => '{"unions":[],"branches":[],"states":[]}',
        'all_locations' => true,
        'version' => 1,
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
     * A new random code salt (16 bytes, hex): every deal has its own (ADR-045).
     */
    public static function newSalt(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<PartnerBrand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(PartnerBrand::class, 'brand_id')->withoutGlobalScope(PartnerScope::class);
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Term::class, 'category_term_id');
    }

    /**
     * The shops chosen when all_locations is false (whatever their status).
     *
     * @return BelongsToMany<PartnerLocation, $this>
     */
    public function chosenLocations(): BelongsToMany
    {
        return $this->belongsToMany(PartnerLocation::class, 'offer_locations', 'offer_id', 'location_id')
            ->withoutGlobalScope(PartnerScope::class);
    }

    /**
     * The open shops the deal runs at now.
     *
     * @return Builder<PartnerLocation>
     */
    public function locations(): Builder
    {
        $query = PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_locations.partner_id', $this->partner_id)
            ->where('partner_locations.status', LocationStatus::Active->value);
        if (! $this->all_locations) {
            $query->whereIn('partner_locations.id', fn ($q) => $q->select('location_id')->from('offer_locations')->where('offer_id', $this->id));
        }

        return $query->orderBy('partner_locations.name')->orderBy('partner_locations.id');
    }

    /**
     * The title in the locale, then English.
     */
    public function title(?string $locale = null): string
    {
        return $this->text('title', $locale) ?? '';
    }

    /**
     * A locale => text column in the locale, then English, or null when empty.
     */
    public function text(string $column, ?string $locale = null): ?string
    {
        $values = $this->getAttribute($column);
        if (! is_array($values)) {
            return null;
        }
        $locale ??= App::getLocale();
        foreach ([$locale, 'en'] as $try) {
            $value = $values[$try] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }

    public function isLive(): bool
    {
        return $this->status === OfferStatus::Live;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [OfferStatus::Draft, OfferStatus::ChangesRequested], true);
    }

    /**
     * "15% off", "₦500 off", "₦3,500" or "Free :item".
     */
    public function savingText(?string $locale = null): string
    {
        return SavingText::of($this, $locale);
    }

    protected static function newFactory(): OfferFactory
    {
        return OfferFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience' => OfferAudience::class,
            'type' => OfferType::class,
            'discount_type' => DiscountType::class,
            'status' => OfferStatus::class,
            'title' => 'array',
            'summary' => 'array',
            'terms' => 'array',
            'exclusions' => 'array',
            'schedule' => 'array',
            'limits' => 'array',
            'targeting' => 'array',
            'meta' => 'array',
            'all_locations' => 'boolean',
            'discount_bps' => 'integer',
            'discount_kobo' => 'integer',
            'max_discount_kobo' => 'integer',
            'min_spend_kobo' => 'integer',
            'normal_price_kobo' => 'integer',
            'estimate_spend_kobo' => 'integer',
            'version' => 'integer',
            'code_salt' => 'encrypted',
            'static_code' => 'encrypted',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'featured_until' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'went_live_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }
}
