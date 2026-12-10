<?php

declare(strict_types=1);

namespace Modules\Offers\Rules;

use Carbon\CarbonImmutable;
use Modules\Offers\Data\OfferDraft;
use Modules\Offers\Enums\DiscountType;
use Modules\Offers\Enums\OfferType;
use Modules\Offers\Support\SavingText;
use Modules\Partners\Models\Partner;

/**
 * The guardrails on a deal (S5.11, PTR-05, PARTNERS §6). Errors block
 * sending it: a discount below the minimum, a same-code-for-everyone deal
 * above its cap (its code is never checked, ADR-045), an end beyond the
 * longest run, a member-price deal before in-app sales, a title empty or over
 * 80 characters, terms over the longest, and a category that must say what is
 * not included without exclusions. Warnings are shown: terms mostly in
 * capitals, "terms apply" with no terms, words that need a second look, and a
 * discount over half.
 */
final class Guardrails
{
    public const int TITLE_MAX = 80;

    /** Discounts over this (in basis points, or as a share of the normal price) get the "Can you keep this up?" warning. */
    public const int BIG_BPS = 5000;

    public function check(OfferDraft $draft, Partner $partner): GuardrailResult
    {
        $errors = [];
        $warnings = [];
        $error = function (string $key, string $field, array $replace = []) use (&$errors): void {
            $errors[] = new Guardrail($key, $field, (string) __('offers.guardrails.'.$key, $replace), true);
        };
        $warn = function (string $key, string $field, array $replace = []) use (&$warnings): void {
            $warnings[] = new Guardrail($key, $field, (string) __('offers.guardrails.'.$key, $replace), false);
        };

        $minBps = self::int('offers.min_discount_bps');
        $minKobo = self::int('offers.min_discount_kobo');
        if ($draft->discountType === DiscountType::Percent && (int) $draft->discountBps < $minBps) {
            $error('min_percent', 'discount_bps', ['min' => SavingText::percent($minBps).'%']);
        }
        if ($draft->discountType === DiscountType::Amount && (int) $draft->discountKobo < $minKobo) {
            $error('min_amount', 'discount_kobo', ['min' => money($minKobo)->format()]);
        }
        if ($draft->type === OfferType::InstoreStatic) {
            $capBps = self::int('offers.static_max_discount_bps');
            $capKobo = self::int('offers.static_max_discount_kobo');
            $over = match ($draft->discountType) {
                DiscountType::Percent => (int) $draft->discountBps > $capBps,
                DiscountType::Amount => (int) $draft->discountKobo > $capKobo,
                DiscountType::FixedPrice => (int) $draft->normalPriceKobo - (int) $draft->discountKobo > $capKobo,
                DiscountType::Freebie => false,
            };
            if ($over) {
                $error('static_max', 'type', ['percent' => SavingText::percent($capBps).'%', 'amount' => money($capKobo)->format()]);
            }
        }
        if ($draft->endsAt !== null) {
            $days = self::int('offers.max_days_live');
            $from = $draft->startsAt ?? CarbonImmutable::now();
            if ($draft->endsAt->greaterThan($from->addDays($days))) {
                $error('too_long', 'ends_at', ['days' => $days]);
            }
        }
        if ($draft->type === OfferType::MemberPrice) {
            $error('member_price', 'type');
        }
        $title = trim($draft->title['en'] ?? '');
        $longest = max(array_map(fn (string $t): int => mb_strlen(trim($t)), [...array_values($draft->title), '']));
        if ($title === '' || $longest > self::TITLE_MAX) {
            $error('title', 'title', ['max' => self::TITLE_MAX]);
        }
        $termsMax = self::int('offers.guardrails.terms_max_chars');
        foreach ($draft->terms as $terms) {
            if (mb_strlen($terms) > $termsMax) {
                $error('terms_long', 'terms', ['max' => $termsMax]);

                break;
            }
        }
        $needsExclusions = setting('offers.guardrails.exclusions_categories');
        if (is_array($needsExclusions) && in_array($draft->category, $needsExclusions, true) && self::blank($draft->exclusions)) {
            $error('exclusions', 'exclusions', ['category' => mb_strtolower((string) __('offers.terms.offer_category.'.$draft->category))]);
        }

        $termsText = implode(' ', $draft->terms);
        if (self::mostlyCapitals($termsText)) {
            $warn('capitals', 'terms');
        }
        $front = mb_strtolower(implode(' ', [...array_values($draft->title), ...array_values($draft->summary)]));
        if (str_contains($front, 'terms apply') && self::blank($draft->terms)) {
            $warn('terms_apply', 'terms');
        }
        $words = setting('offers.guardrails.review_words');
        $all = $front.' '.mb_strtolower($termsText);
        foreach (is_array($words) ? $words : [] as $word) {
            if (is_string($word) && $word !== '' && str_contains($all, mb_strtolower($word))) {
                $warn('review_words', 'title', ['word' => $word]);

                break;
            }
        }
        $big = match ($draft->discountType) {
            DiscountType::Percent => (int) $draft->discountBps > self::BIG_BPS,
            DiscountType::FixedPrice => $draft->normalPriceKobo !== null && $draft->normalPriceKobo > 0
                && ($draft->normalPriceKobo - (int) $draft->discountKobo) * 10000 > self::BIG_BPS * $draft->normalPriceKobo,
            default => false,
        };
        if ($big) {
            $warn('big_discount', 'discount_bps');
        }

        return new GuardrailResult($errors, $warnings);
    }

    /**
     * Whether over 60% of the letters are capitals (at least 10 letters).
     */
    public static function mostlyCapitals(string $text): bool
    {
        $letters = preg_replace('/[^\p{L}]/u', '', $text) ?? '';
        $count = mb_strlen($letters);
        if ($count < 10) {
            return false;
        }
        $upper = mb_strlen(preg_replace('/[^\p{Lu}]/u', '', $letters) ?? '');

        return $upper * 10 > $count * 6;
    }

    /**
     * @param  array<string, string>  $texts
     */
    private static function blank(array $texts): bool
    {
        foreach ($texts as $text) {
            if (trim($text) !== '') {
                return false;
            }
        }

        return true;
    }

    private static function int(string $key): int
    {
        $value = setting($key);

        return is_int($value) ? $value : 0;
    }
}
