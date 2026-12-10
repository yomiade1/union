<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Core\Taxonomy\Terms;
use Modules\Identity\Models\User;
use Modules\Offers\Audit\OffersAuditAction;
use Modules\Offers\Enums\DiscountType;
use Modules\Offers\Enums\OfferType;
use Modules\Offers\Exceptions\InvalidOffer;
use Modules\Offers\Models\Offer;
use Modules\Offers\Rules\OfferLimits;
use Modules\Offers\Rules\OfferSchedule;
use Modules\Offers\Rules\Targeting;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Saves one field of a deal from the builder (S5.12, PTR-05): offers.deals.manage
 * at the deal's partner, while the deal is a draft or needs changes (a live deal
 * changes through S5.23). Each field is checked on its own; the database checks
 * the saving fields fit the discount type, so changing the type fills a
 * sensible value. Audit offers.offer.updated with the field name, at most once
 * a minute per field and person.
 */
final readonly class SaveOfferField
{
    /** Fields the builder saves. */
    public const array FIELDS = [
        'brand_id', 'category', 'title', 'summary', 'terms', 'exclusions', 'type', 'discount_type', 'discount_bps', 'discount_kobo',
        'max_discount_kobo', 'min_spend_kobo', 'normal_price_kobo', 'static_code', 'link_url', 'all_locations', 'locations',
        'starts_at', 'ends_at', 'schedule', 'limits', 'targeting', 'estimate_spend_kobo',
    ];

    /** Longest text per locale. */
    public const array TEXT_MAX = ['title' => 120, 'summary' => 300, 'terms' => 4000, 'exclusions' => 1000];

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private Terms $terms,
        private Repository $cache,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException keyed by the field
     */
    public function handle(User $actor, Offer $offer, string $field, mixed $value): Offer
    {
        $partner = OfferAccess::partner($actor, $offer);
        if (! $offer->isEditable()) {
            throw new LogicException('Only a draft deal or one that needs changes is edited here.');
        }
        if (! in_array($field, self::FIELDS, true)) {
            throw new InvalidArgumentException("Unknown deal field [{$field}].");
        }

        $this->db->transaction(function () use ($offer, $field, $value): void {
            if ($field === 'locations') {
                $this->locations($offer, $value);

                return;
            }
            $offer->forceFill($this->values($offer, $field, $value))->save();
        });

        if ($this->cache->add('offers:updated:'.$actor->id.':'.$offer->id.':'.$field, true, 60)) {
            $this->audit->by($actor)->record(OffersAuditAction::OFFER_UPDATED, $offer, meta: [
                'partner' => $partner->ulid,
                'offer' => $offer->ulid,
                'fields' => [$field],
            ]);
        }

        return $offer->refresh();
    }

    /**
     * The columns to write for one field.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function values(Offer $offer, string $field, mixed $value): array
    {
        $fail = fn (string $key = '', array $replace = []): ValidationException => ValidationException::withMessages([
            $field => __('offers.builder.errors.'.($key === '' ? $field : $key), $replace),
        ]);

        switch ($field) {
            case 'title':
            case 'summary':
            case 'terms':
            case 'exclusions':
                $texts = self::texts($value, self::TEXT_MAX[$field]) ?? throw $fail('text', ['max' => self::TEXT_MAX[$field]]);
                if ($field === 'title' && trim($texts['en'] ?? '') === '') {
                    throw $fail('title');
                }

                return [$field => $texts];
            case 'brand_id':
                $id = is_numeric($value) ? (int) $value : null;
                if ($id !== null && ! PartnerBrand::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $offer->partner_id)->whereKey($id)->exists()) {
                    throw $fail();
                }

                return ['brand_id' => $id];
            case 'category':
                $term = is_string($value) ? $this->terms->find('offer_category', $value) : null;

                return ['category_term_id' => ($term ?? throw $fail())->id];
            case 'type':
                $type = OfferType::tryFrom(is_string($value) ? $value : '') ?? throw $fail();
                if (! $type->available()) {
                    throw $fail('type_unavailable');
                }

                return ['type' => $type, 'static_code' => $type === OfferType::InstoreStatic ? $offer->static_code : null,
                    'link_url' => $type === OfferType::OnlineLink ? $offer->link_url : null];
            case 'discount_type':
                $type = DiscountType::tryFrom(is_string($value) ? $value : '') ?? throw $fail();
                $minKobo = setting('offers.min_discount_kobo');
                $minKobo = is_int($minKobo) && $minKobo > 0 ? $minKobo : 20000;

                return match ($type) {
                    DiscountType::Percent => ['discount_type' => $type, 'discount_bps' => $offer->discount_bps ?? 1000],
                    DiscountType::Amount => ['discount_type' => $type, 'discount_kobo' => $offer->discount_kobo ?? $minKobo],
                    DiscountType::FixedPrice => ['discount_type' => $type, 'normal_price_kobo' => $offer->normal_price_kobo ?? 2 * ($offer->discount_kobo ?? $minKobo),
                        'discount_kobo' => $offer->discount_kobo ?? $minKobo],
                    DiscountType::Freebie => ['discount_type' => $type],
                };
            case 'discount_bps':
                $bps = self::whole($value, 1, 10000);
                if ($bps === null && $offer->discount_type === DiscountType::Percent) {
                    throw $fail('required');
                }

                return ['discount_bps' => $bps === false ? throw $fail('range') : $bps];
            case 'discount_kobo':
            case 'normal_price_kobo':
            case 'max_discount_kobo':
            case 'min_spend_kobo':
            case 'estimate_spend_kobo':
                $kobo = self::whole($value, $field === 'min_spend_kobo' ? 0 : 1, 1000000000000);
                if ($kobo === false) {
                    throw $fail('money');
                }
                if ($kobo === null && (($field === 'discount_kobo' && in_array($offer->discount_type, [DiscountType::Amount, DiscountType::FixedPrice], true))
                    || ($field === 'normal_price_kobo' && $offer->discount_type === DiscountType::FixedPrice))) {
                    throw $fail('required');
                }
                if ($offer->discount_type === DiscountType::FixedPrice && $kobo !== null
                    && (($field === 'discount_kobo' && $kobo >= (int) $offer->normal_price_kobo) || ($field === 'normal_price_kobo' && $kobo <= (int) $offer->discount_kobo))) {
                    throw $fail('member_price');
                }

                return [$field => $kobo];
            case 'static_code':
                $code = is_string($value) ? strtoupper(trim($value)) : '';
                if ($code !== '' && preg_match('/^[A-Z0-9]{4,20}$/', $code) !== 1) {
                    throw $fail();
                }

                return ['static_code' => $code === '' ? null : $code];
            case 'link_url':
                $url = is_string($value) ? trim($value) : '';
                if ($url !== '' && Validator::make(['u' => $url], ['u' => ['url:https', 'max:500']])->fails()) {
                    throw $fail();
                }

                return ['link_url' => $url === '' ? null : $url];
            case 'all_locations':
                return ['all_locations' => (bool) $value];
            case 'starts_at':
            case 'ends_at':
                $at = $value === null || $value === '' ? null : ($value instanceof CarbonImmutable ? $value : throw $fail());
                $starts = $field === 'starts_at' ? $at : $offer->starts_at;
                $ends = $field === 'ends_at' ? $at : $offer->ends_at;
                if ($starts !== null && $ends !== null && $ends->lessThanOrEqualTo($starts)) {
                    throw ValidationException::withMessages(['ends_at' => __('offers.builder.errors.ends_at')]);
                }

                // Kept in the app's timezone: a Lagos time is the same moment.
                return [$field => $at?->setTimezone((string) config('app.timezone'))];
            case 'schedule':
            case 'limits':
            case 'targeting':
                try {
                    $rule = match ($field) {
                        'schedule' => OfferSchedule::fromArray(is_array($value) ? $value : []),
                        'limits' => OfferLimits::fromArray(is_array($value) ? $value : []),
                        default => Targeting::fromArray(is_array($value) ? $value : []),
                    };
                } catch (InvalidOffer $e) {
                    throw ValidationException::withMessages([$e->field => __('offers.invalid.'.$e->reason)]);
                }

                return [$field => $rule->toArray()];
        }

        throw new InvalidArgumentException("Unknown deal field [{$field}].");
    }

    /**
     * The chosen shops: the partner's open locations only.
     *
     * @throws ValidationException
     */
    private function locations(Offer $offer, mixed $value): void
    {
        $ids = array_values(array_unique(array_map('intval', array_filter(is_array($value) ? $value : [], 'is_numeric'))));
        $open = PartnerLocation::query()->withoutGlobalScope(PartnerScope::class)->where('partner_id', $offer->partner_id)
            ->where('status', LocationStatus::Active->value)->whereKey($ids)->count();
        if ($open !== count($ids)) {
            throw ValidationException::withMessages(['locations' => __('offers.builder.errors.locations')]);
        }
        DB::table('offer_locations')->where('offer_id', $offer->id)->whereNotIn('location_id', $ids)->delete();
        DB::table('offer_locations')->insertOrIgnore(array_map(fn (int $id): array => ['offer_id' => $offer->id, 'location_id' => $id], $ids));
        $offer->touch();
    }

    /**
     * Locale => text, trimmed, empty ones left out, each within $max; null when the shape is wrong.
     *
     * @return array<string, string>|null
     */
    private static function texts(mixed $value, int $max): ?array
    {
        if (! is_array($value)) {
            return null;
        }
        $locales = setting('core.locales');
        $locales = is_array($locales) ? $locales : ['en'];
        $out = [];
        foreach ($value as $locale => $text) {
            if (! is_string($locale) || ! in_array($locale, $locales, true) || ($text !== null && ! is_string($text))) {
                return null;
            }
            $text = trim((string) $text);
            if (mb_strlen($text) > $max) {
                return null;
            }
            if ($text !== '') {
                $out[$locale] = $text;
            }
        }

        return $out;
    }

    /**
     * A whole number in range, null when empty, false when not a whole number in range.
     */
    private static function whole(mixed $value, int $min, int $max): int|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            return false;
        }
        $value = (int) $value;

        return $value < $min || $value > $max ? false : $value;
    }
}
