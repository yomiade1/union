<?php

declare(strict_types=1);

namespace Modules\Members\Settings;

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingsSchema;
use App\Support\Settings\SettingType;
use Modules\Members\Enums\MatchOutcome;
use Modules\Members\Matching\MatchRules;
use Modules\Members\Settings\Rules\MonthsOrder;

/**
 * Members settings (M3). Union-level values are set at the platform or by a union
 * and can be locked at the platform. Later slices add their groups here.
 */
final class Schema implements SettingsSchema
{
    public const array UNION_LEVELS = ['platform', 'union'];

    public static function definitions(): array
    {
        return [
            // Months between membership re-checks; 0 = never (S3.16).
            self::make('members.recheck_months', 'members.membership')->type(SettingType::Integer)->default(12)
                ->rules(['min:0', 'max:60'])->scopes(self::UNION_LEVELS)->lockable(),
            // Whether a new member list re-checks the confirmed members it covers (S3.16).
            self::make('members.recheck_on_list_upload', 'members.membership')->type(SettingType::Boolean)->default(true)
                ->scopes(self::UNION_LEVELS)->lockable(),
            // Days an open re-check waits for the union before the member's card stops (S3.16).
            self::make('members.recheck_grace_days', 'members.membership')->type(SettingType::Integer)->default(30)
                ->rules(['min:7', 'max:180'])->scopes(self::UNION_LEVELS)->lockable(),
            // Whether retired members keep member access.
            self::make('members.retired_access', 'members.membership')->type(SettingType::Boolean)->default(true)
                ->scopes(self::UNION_LEVELS)->lockable(),
            // Family members a confirmed member may add; 0 = family members off (S3.18, MEM-05).
            self::make('members.family_max', 'members.membership')->type(SettingType::Integer)->default(4)
                ->rules(['min:0', 'max:10'])->scopes(self::UNION_LEVELS)->lockable(),
            // Family members a member may try to add in a day, refused tries included: each addition
            // sends a text, and refusals say whether a number belongs to a member (M3 close review).
            self::make('members.family_adds_per_day', 'members.membership')->type(SettingType::Integer)->default(6)
                ->rules(['min:1', 'max:50']),
            // Largest member list file a union may upload, in MB (S3.04).
            self::make('members.lists.max_upload_mb', 'members.lists')->type(SettingType::Integer)->default(10)
                ->rules(['min:1', 'max:50']),
            // Most rows a member list may have; a longer list fails (S3.04).
            self::make('members.lists.max_rows', 'members.lists')->type(SettingType::Integer)->default(200000)
                ->rules(['min:1000', 'max:1000000']),
            // Days an uploaded list file is kept after processing, then purged (S3.05).
            self::make('members.lists.file_keep_days', 'members.lists')->type(SettingType::Integer)->default(30)
                ->rules(['min:1', 'max:90']),
            // Months after a list comes into use before the union is asked for a fresh one; 0 = no reminders (S3.05).
            self::make('members.lists.reupload_months', 'members.lists')->type(SettingType::Integer)->default(6)
                ->rules(['min:0', 'max:24'])->scopes(self::UNION_LEVELS)->lockable(),
            // Matching rules (S3.07, CONFIGURATION §7), read at the member's organisation.
            self::make('members.verification.auto_approve', 'members.matching')->type(SettingType::Select)
                ->options([MatchRules::AUTO_LIST_MATCH, MatchRules::AUTO_NEVER])->default(MatchRules::AUTO_LIST_MATCH)
                ->scopes(self::UNION_LEVELS)->lockable(),
            self::make('members.matching.fields', 'members.matching')->type(SettingType::MultiSelect)
                ->options([MatchRules::FIELD_SURNAME, MatchRules::FIELD_FIRST_NAME, MatchRules::FIELD_BRANCH])
                ->default([MatchRules::FIELD_SURNAME])->scopes(self::UNION_LEVELS)->lockable(),
            self::make('members.matching.surname', 'members.matching')->type(SettingType::Select)
                ->options([MatchRules::SURNAME_EXACT, MatchRules::SURNAME_CLOSE])->default(MatchRules::SURNAME_EXACT)
                ->scopes(self::UNION_LEVELS)->lockable(),
            self::make('members.matching.on_mismatch', 'members.matching')->type(SettingType::Select)
                ->options([MatchOutcome::Review->value, MatchOutcome::Reject->value])->default(MatchOutcome::Review->value)
                ->scopes(self::UNION_LEVELS)->lockable(),
            self::make('members.matching.not_on_list', 'members.matching')->type(SettingType::Select)
                ->options([MatchOutcome::Review->value, MatchOutcome::Reject->value])->default(MatchOutcome::Review->value)
                ->scopes(self::UNION_LEVELS)->lockable(),
            // Proofs (staff number and payslip together) one person may send in a Lagos day.
            self::make('members.verification.attempts_per_day', 'members.matching')->type(SettingType::Integer)->default(5)
                ->rules(['min:1', 'max:20']),
            // Payslip photos (S3.09): whether people may send one, days kept after the decision, largest photo.
            self::make('members.verification.payslip_enabled', 'members.payslips')->type(SettingType::Boolean)->default(true)
                ->scopes(self::UNION_LEVELS)->lockable(),
            self::make('members.verification.payslip_retention_days', 'members.payslips')->type(SettingType::Integer)->default(30)
                ->rules(['min:1', 'max:90']),
            self::make('members.payslip.max_mb', 'members.payslips')->type(SettingType::Integer)->default(5)
                ->rules(['min:1', 'max:10']),
            // Referrals (S3.19, MEM-07): on or off, the reward recorded for each side (kobo; paid in M6), and the most
            // referrals one member may record in a Lagos month before the rest are recorded as void.
            self::make('members.referrals_enabled', 'members.referrals')->type(SettingType::Boolean)->default(true),
            self::make('members.referral_reward_kobo', 'members.referrals')->type(SettingType::Money)->default(20000)
                ->rules(['min:0', 'max:10000000']),
            self::make('members.referral.max_per_month', 'members.referrals')->type(SettingType::Integer)->default(20)
                ->rules(['min:1', 'max:1000']),
            // Privacy (S3.20, ADR-036): days to answer a data request (its due date), days an export file is kept,
            // and minutes a text-message code re-check lasts before a download or data request.
            self::make('members.privacy.request_days', 'members.privacy')->type(SettingType::Integer)->default(30)
                ->rules(['min:1', 'max:30']),
            self::make('members.privacy.export_keep_days', 'members.privacy')->type(SettingType::Integer)->default(7)
                ->rules(['min:1', 'max:30']),
            self::make('members.reauth_minutes', 'members.privacy')->type(SettingType::Integer)->default(10)
                ->rules(['min:1', 'max:60']),
            // Inactive accounts (S3.21): warned by text, then removed (anonymised) when still unused; removal must come after the warning.
            self::make(MonthsOrder::WARN, 'members.privacy')->type(SettingType::Integer)->default(23)
                ->rules(['min:6', 'max:119', new MonthsOrder(MonthsOrder::DELETE, false)]),
            self::make(MonthsOrder::DELETE, 'members.privacy')->type(SettingType::Integer)->default(24)
                ->rules(['min:12', 'max:120', new MonthsOrder(MonthsOrder::WARN, true)]),
            // Days the phone may show the saved member card without data (S3.14, S3.15).
            self::make('members.card.offline_days', 'members.card')->type(SettingType::Integer)->default(30)
                ->rules(['min:1', 'max:365']),
        ];
    }

    private static function make(string $key, string $group): SettingDefinition
    {
        return SettingDefinition::make($key)
            ->group($group)
            ->label('members.settings.'.str_replace('.', '_', $key))
            ->permission('members.settings.manage');
    }
}
