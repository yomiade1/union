<?php

declare(strict_types=1);

namespace Modules\Offers\View;

use Illuminate\Support\Facades\App;
use Modules\Identity\Models\User;
use Modules\Offers\Enums\DiscountType;
use Modules\Offers\Enums\LimitPeriod;
use Modules\Offers\Models\Offer;
use Modules\Offers\Rules\OfferLimits;
use Modules\Offers\Rules\OfferSchedule;
use Modules\Offers\Support\SavingText;
use Modules\Partners\Locations\OpeningHours;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Panels\Partner\Resources\BrandResource;
use Throwable;

/**
 * A deal as members see it (S5.13, PTR-05): the only place that formats deals
 * for members; the member pages (S5.19 to S5.22) and the builder's preview read
 * it, so the preview matches the app. Member words: "deal" and "code".
 */
final readonly class DealView
{
    /**
     * @param  list<array{label: string, value: string}>  $facts
     * @param  list<array{title: string, meta: string}>  $where
     * @param  list<string>  $how
     */
    public function __construct(
        public string $ulid,
        public string $title,
        public string $saving,
        public string $stubBig,
        public string $stubUnit,
        public string $partner,
        public ?string $logoUrl,
        public string $initials,
        public int $hue,
        public string $kind,
        public ?string $estimate,
        public array $facts,
        public array $where,
        public array $how,
    ) {}

    public static function for(Offer $offer, ?User $user = null, ?string $locale = null): self
    {
        $locale ??= App::getLocale();
        $brand = $offer->brand_id === null ? null : PartnerBrand::query()->withoutGlobalScopes()->with('logo')->find($offer->brand_id);
        $name = $brand instanceof PartnerBrand ? $brand->name : (string) ($offer->partner->trading_name ?? '');
        [$big, $unit] = self::stub($offer, $locale);

        return new self(
            ulid: $offer->ulid,
            title: $offer->title($locale),
            saving: SavingText::of($offer, $locale),
            stubBig: $big,
            stubUnit: $unit,
            partner: $name,
            logoUrl: $brand instanceof PartnerBrand ? BrandResource::logoUrl($brand) : null,
            initials: BrandResource::initials($name),
            hue: (crc32($name) % 5) + 1,
            kind: (string) __('offers.deal.kind.'.($offer->type->online() ? 'online' : ($offer->type->value === 'referral' ? 'referral' : 'instore')), [], $locale),
            estimate: self::estimate($offer, $locale),
            facts: self::facts($offer, $locale),
            where: $offer->type->online() ? [] : self::where($offer),
            how: self::how($offer, $locale),
        );
    }

    /**
     * The stub's big and small lines: "15%" "off", "₦500" "off", "₦3,500" "price", "Free".
     *
     * @return array{0: string, 1: string}
     */
    private static function stub(Offer $offer, string $locale): array
    {
        return match ($offer->discount_type) {
            DiscountType::Percent => [SavingText::percent((int) $offer->discount_bps).'%', (string) __('offers.deal.stub.off', [], $locale)],
            DiscountType::Amount => [money((int) $offer->discount_kobo)->format($locale), (string) __('offers.deal.stub.off', [], $locale)],
            DiscountType::FixedPrice => [money((int) $offer->discount_kobo)->format($locale), (string) __('offers.deal.stub.price', [], $locale)],
            DiscountType::Freebie => [(string) __('offers.deal.stub.free', [], $locale), ''],
        };
    }

    /**
     * "About ₦1,020 saved on a ₦6,800 bill" when the partner's average bill is known (percent deals).
     */
    private static function estimate(Offer $offer, string $locale): ?string
    {
        $bill = $offer->estimate_spend_kobo;
        if ($bill === null || $offer->discount_type !== DiscountType::Percent) {
            return null;
        }
        $saved = intdiv($bill * (int) $offer->discount_bps + 5000, 10000);
        if ($offer->max_discount_kobo !== null) {
            $saved = min($saved, $offer->max_discount_kobo);
        }

        return (string) __('offers.deal.about_saved', ['amount' => money($saved)->format($locale), 'bill' => money($bill)->format($locale)], $locale);
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private static function facts(Offer $offer, string $locale): array
    {
        $facts = [];
        if ($offer->ends_at !== null) {
            $facts[] = ['label' => (string) __('offers.deal.ends', [], $locale), 'value' => $offer->ends_at->setTimezone(OpeningHours::TIMEZONE)->translatedFormat('j M Y')];
        }
        try {
            $limits = OfferLimits::fromArray($offer->limits);
        } catch (Throwable) {
            $limits = null;
        }
        if ($limits?->perMember !== null) {
            $facts[] = ['label' => (string) __('offers.deal.use', [], $locale), 'value' => $limits->period === LimitPeriod::Ever
                ? trans_choice('offers.deal.times_total', $limits->perMember, ['count' => $limits->perMember], $locale)
                : trans_choice('offers.deal.times', $limits->perMember, ['count' => $limits->perMember, 'period' => __('offers.builder.periods.'.$limits->period->value, [], $locale)], $locale)];
        }
        if ($offer->min_spend_kobo !== null) {
            $facts[] = ['label' => (string) __('offers.deal.min_spend', [], $locale), 'value' => money($offer->min_spend_kobo)->format($locale)];
        }
        $not = $offer->text('exclusions', $locale);
        if ($not !== null) {
            $facts[] = ['label' => (string) __('offers.deal.not_included', [], $locale), 'value' => $not];
        }
        try {
            $schedule = OfferSchedule::fromArray($offer->schedule);
            if (! $schedule->isEmpty()) {
                $facts[] = ['label' => (string) __('offers.deal.open', [], $locale), 'value' => OpeningHours::fromArray($schedule->toArray())->summary()];
            }
        } catch (Throwable) {
            // A schedule that cannot be read is left out.
        }

        return $facts;
    }

    /**
     * @return list<array{title: string, meta: string}>
     */
    private static function where(Offer $offer): array
    {
        return array_values($offer->locations()->limit(5)->get()->map(function (PartnerLocation $shop): array {
            try {
                $hours = OpeningHours::fromArray($shop->hours)->summary();
            } catch (Throwable) {
                $hours = '';
            }

            return ['title' => $shop->name, 'meta' => trim($shop->address.($hours === '' ? '' : ' · '.$hours))];
        })->all());
    }

    /**
     * @return list<string>
     */
    private static function how(Offer $offer, string $locale): array
    {
        $kind = $offer->type->online() ? 'online' : ($offer->type->value === 'referral' ? 'referral' : 'instore');

        return array_values(array_map('strval', (array) __('offers.deal.how.'.$kind, [], $locale)));
    }
}
