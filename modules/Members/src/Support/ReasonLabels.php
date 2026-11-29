<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use Modules\Members\Enums\MatchReason;
use Modules\Members\Models\MemberListRow;

/**
 * Why an open verification needs a person (S3.12): badge text and colour for
 * union staff. A list row's cells are decrypted only to fill the one badge that
 * names them (the surname or branch on the list).
 */
final class ReasonLabels
{
    public static function label(?string $reason, ?MemberListRow $row = null): string
    {
        $match = MatchReason::tryFrom((string) $reason);
        if ($match === null) {
            return '—';
        }

        return match ($match) {
            MatchReason::SurnameClose, MatchReason::SurnameMismatch => __('members.approvals.reasons.surname', ['list' => self::cell($row, 'surname')]),
            MatchReason::BranchMismatch => __('members.approvals.reasons.branch_mismatch', ['branch' => self::cell($row, 'branch')]),
            default => __('members.approvals.reasons.'.$match->value),
        };
    }

    /**
     * Filament colour: info for a photo to look at, danger when the list does not
     * back the person, warning for a near match.
     */
    public static function colour(?string $reason): string
    {
        return match (MatchReason::tryFrom((string) $reason)) {
            MatchReason::Payslip => 'info',
            MatchReason::NotOnList, MatchReason::NoList, MatchReason::NotOnNewList, MatchReason::StaffNoInUse => 'danger',
            default => 'warning',
        };
    }

    /**
     * Filter options: every reason a person can be asked to decide.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (MatchReason::cases() as $reason) {
            if ($reason === MatchReason::Matched) {
                continue;
            }
            $options[$reason->value] = match ($reason) {
                MatchReason::SurnameClose => __('members.approvals.reasons.surname_close'),
                MatchReason::SurnameMismatch => __('members.approvals.reasons.surname_mismatch'),
                MatchReason::BranchMismatch => __('members.approvals.reasons.branch_any'),
                default => __('members.approvals.reasons.'.$reason->value),
            };
        }

        return $options;
    }

    private static function cell(?MemberListRow $row, string $key): string
    {
        $raw = $row === null ? [] : $row->raw;
        $value = $raw[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : '—';
    }
}
