<?php

declare(strict_types=1);

namespace Modules\Partners\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;
use Modules\Partners\Changes\ChangeRules;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\PartnerTier;
use Modules\Partners\Settings\Rules\NameScoreOrder;
use Modules\Partners\Support\PartnerTerms;

/**
 * Partners settings (CONFIGURATION §14). Platform scope only: partners are not
 * in the organisation tree. Groups partners.apply, partners.portal,
 * partners.requirements, partners.documents, partners.checks,
 * partners.locations and partners.agreements are filled by the M4 slices that
 * use them.
 */
final class Schema implements SettingsSchema
{
    /**
     * @return list<SettingDefinition>
     */
    public static function definitions(): array
    {
        return [
            // Categories refused at apply, with nothing stored (S4.05, PARTNERS §5).
            self::make('partners.apply.restricted_categories', 'partners.apply')->type(SettingType::MultiSelect)
                ->options(PartnerTerms::CATEGORIES)->optionsFromTerms('partner_category')
                ->default(['betting', 'lending', 'alcohol']),
            // Words that flag a business name for review (restricted_words); never refused.
            self::make('partners.apply.restricted_words', 'partners.apply')->type(SettingType::List)
                ->default(['bet', 'casino', 'loan shark'])->itemRules(['min:2', 'max:40']),
            // How close a business name must be to an existing partner's in the same state to offer "Join your
            // team's account" (S4.07): the pg_trgm similarity in hundredths.
            self::make('partners.duplicates.min_similarity', 'partners.apply')->type(SettingType::Integer)->default(60)
                ->rules(['min:30', 'max:95']),
            // Days a request to join a partner's team waits for an owner before it expires (S4.07).
            self::make('partners.access_requests.expire_days', 'partners.apply')->type(SettingType::Integer)->default(14)
                ->rules(['min:1', 'max:60']),
            // Days a live partner has to meet a requirement added after it went live (S4.08, ADR-039).
            self::make('partners.requirements.grace_days', 'partners.requirements')->type(SettingType::Integer)->default(30)
                ->rules(['min:7', 'max:180']),
            // Working days (Monday to Friday, Lagos) promised for a review (S4.10). Public holidays are not skipped
            // until business hours arrive with the helpdesk (M9).
            self::make('partners.review_sla_days', 'partners.requirements')->type(SettingType::Integer)->default(2)
                ->rules(['min:1', 'max:20']),
            // The review queue (S5.03, ADR-046): new rounds go to reviewers in turn, or wait for someone to take them;
            // reviewers are reminded this many hours before a round is due.
            self::make('partners.review.assignment', 'partners.review')->type(SettingType::Select)
                ->options(['round_robin', 'manual'])->default('round_robin'),
            self::make('partners.review.warn_hours', 'partners.review')->type(SettingType::Integer)->default(4)
                ->rules(['min:1', 'max:48']),
            // Two-person approval (S5.05, ADR-046): partners of these types or tiers, or with any of these flags, need a
            // second reviewer to approve; and the days a rejected partner waits before it can start again.
            self::make('partners.review.two_person_types', 'partners.review')->type(SettingType::MultiSelect)
                ->options(PartnerTerms::TYPES)->optionsFromTerms('partner_type')->default(['national_brand', 'regulated']),
            self::make('partners.review.two_person_tiers', 'partners.review')->type(SettingType::MultiSelect)
                ->options(array_map(fn (PartnerTier $t): string => $t->value, PartnerTier::cases()))->default(['strategic']),
            self::make('partners.review.two_person_flags', 'partners.review')->type(SettingType::MultiSelect)
                ->options(array_map(fn (PartnerFlag $f): string => $f->value, PartnerFlag::cases()))
                ->default(['duplicate_cac', 'restricted_words', 'cac_corrected', 'checks_not_found']),
            self::make('partners.review.reapply_days', 'partners.review')->type(SettingType::Integer)->default(30)
                ->rules(['min:0', 'max:365']),
            // Changes after going live (S5.07, PARTNERS §11, ADR-047): business fields a live partner changes only through
            // a change request staff approve, and whether a location in a state with no open location waits too.
            self::make('partners.changes.review_fields', 'partners.changes')->type(SettingType::MultiSelect)
                ->options(ChangeRules::FIELDS)->default(ChangeRules::DEFAULT_FIELDS),
            self::make('partners.changes.review_new_state', 'partners.changes')->type(SettingType::Boolean)->default(true),
            // Active people one partner may have on its team (S5.08).
            self::make('partners.team.max', 'partners.team')->type(SettingType::Integer)->default(200)
                ->rules(['min:1', 'max:5000']),
            // Partner documents (S4.12, ADR-041): the largest upload (PHP accepts 12 MB since S3.05) and how long a
            // replaced file is kept before the purge removes it.
            self::make('partners.documents.max_mb', 'partners.documents')->type(SettingType::Integer)->default(10)
                ->rules(['min:1', 'max:10']),
            self::make('partners.documents.replaced_keep_days', 'partners.documents')->type(SettingType::Integer)->default(90)
                ->rules(['min:7', 'max:365']),
            // Days before a document's expiry date when its owners are reminded (S4.13).
            self::make('partners.documents.remind_days', 'partners.documents')->type(SettingType::List)->integerItems()
                ->default([30, 14, 3])->itemRules(['min:1', 'max:120'])->rules(['max:5']),
            // Business identity checks (S4.14, ADR-040): the driver (fake answers unavailable in production, so tasks
            // fall back to uploads), the request timeout, a daily cap per partner against cost abuse, the name match
            // scores to pass and to send to review (review below pass), and the cost of each check type.
            self::make('partners.checks.driver', 'partners.checks')->type(SettingType::Select)->options(['fake', 'dojah'])->default('fake'),
            self::make('partners.checks.timeout_seconds', 'partners.checks')->type(SettingType::Integer)->default(5)
                ->rules(['min:1', 'max:30']),
            self::make('partners.checks.per_partner_per_day', 'partners.checks')->type(SettingType::Integer)->default(10)
                ->rules(['min:1', 'max:100']),
            // Checks are not a lookup service (M4 close review): a cap per person (any partner) as well as per partner,
            // and a review flag once a partner's checks have found nothing this many times.
            self::make('partners.checks.per_user_per_day', 'partners.checks')->type(SettingType::Integer)->default(5)
                ->rules(['min:1', 'max:100']),
            self::make('partners.checks.not_found_flag_after', 'partners.checks')->type(SettingType::Integer)->default(3)
                ->rules(['min:1', 'max:20']),
            self::make(NameScoreOrder::PASS, 'partners.checks')->type(SettingType::Integer)->default(85)
                ->rules(['min:50', 'max:100', new NameScoreOrder(NameScoreOrder::REVIEW, true)]),
            self::make(NameScoreOrder::REVIEW, 'partners.checks')->type(SettingType::Integer)->default(60)
                ->rules(['min:0', 'max:99', new NameScoreOrder(NameScoreOrder::PASS, false)]),
            ...array_map(fn (CheckType $type): SettingDefinition => self::make('partners.checks.cost_kobo.'.$type->value, 'partners.checks')
                ->type(SettingType::Money)->default(0)->rules(['max:10000000']), CheckType::cases()),
            // Dojah, the first real check driver (S4.15): live or sandbox (mapped to Dojah's own hosts in DojahDriver, so
            // the key and numbers can never be sent elsewhere: M4 close review), the app ID and the secret key (encrypted,
            // masked, never exported or logged). Without both, checks are unavailable.
            self::make('partners.checks.dojah.environment', 'partners.checks')->type(SettingType::Select)->options(['live', 'sandbox'])
                ->default('live'),
            self::make('partners.checks.dojah.app_id', 'partners.checks')->type(SettingType::String)->rules(['max:100']),
            self::make('partners.checks.dojah.secret_key', 'partners.checks')->type(SettingType::Secret),
            // A CAC registration younger than this many months flags the partner `new_business` for review (S4.16).
            self::make('partners.flags.new_business_months', 'partners.checks')->type(SettingType::Integer)->default(6)
                ->rules(['min:1', 'max:36']),
            // Every partner portal user sets up an authenticator app before using the portal (S4.04, ADR-038).
            self::make('partners.portal.mfa_required', 'partners.portal')->type(SettingType::Boolean)->default(true),
            // Cashier roles may sign in with a phone and a text code, reaching only the cashier screen (S5.09, ADR-048).
            self::make('partners.portal.phone_sign_in', 'partners.portal')->type(SettingType::Boolean)->default(true),
            // Brands (S4.18, PARTNERS §14 multi-brand): the most one partner may have, and the largest logo upload in MB.
            self::make('partners.brands.max', 'partners.portal')->type(SettingType::Integer)->default(20)
                ->rules(['min:1', 'max:200']),
            self::make('partners.brands.logo_max_mb', 'partners.portal')->type(SettingType::Integer)->default(2)
                ->rules(['min:1', 'max:10']),
            // How long browsers and proxies may keep a logo of a partner that is not live yet (M4 close review); a live
            // partner's logo is kept a year (a new logo is a new address).
            self::make('partners.brands.logo_cache_seconds', 'partners.portal')->type(SettingType::Integer)->default(3600)
                ->rules(['min:0', 'max:86400']),
            // Locations (S4.19): the most open locations one partner may have.
            self::make('partners.locations.max', 'partners.locations')->type(SettingType::Integer)->default(5000)
                ->rules(['min:1', 'max:100000']),
            // Bulk location import (S4.21): the most rows in one file, and the largest file in MB.
            self::make('partners.locations.import_max_rows', 'partners.locations')->type(SettingType::Integer)->default(2000)
                ->rules(['min:100', 'max:20000']),
            self::make('partners.locations.import_max_mb', 'partners.locations')->type(SettingType::Integer)->default(5)
                ->rules(['min:1', 'max:10']),
            // Agreements (S4.22, ADR-042): days of notice before a new version starts, when partners signed an earlier one.
            self::make('partners.agreements.notice_days', 'partners.agreements')->type(SettingType::Integer)->default(30)
                ->rules(['min:0', 'max:90']),
        ];
    }

    private static function make(string $key, string $group): SettingDefinition
    {
        return SettingDefinition::make($key)
            ->group($group)
            ->label('partners.settings.'.str_replace('.', '_', $key))
            ->permission('partners.settings.manage');
    }
}
