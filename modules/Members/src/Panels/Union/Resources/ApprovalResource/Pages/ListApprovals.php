<?php

declare(strict_types=1);

namespace Modules\Members\Panels\Union\Resources\ApprovalResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberList;
use Modules\Members\Panels\Union\Resources\ApprovalResource;

/**
 * Prototype "Approvals" (SCREENS['union-approvals']): how many are waiting, how
 * many joined on their own, the privacy banner, then the queue.
 */
final class ListApprovals extends ListRecords
{
    protected static string $resource = ApprovalResource::class;

    /**
     * Livewire state only: a name typed in the search box stays out of the address bar.
     *
     * @var ?string
     */
    public $tableSearch = '';

    public function getTitle(): string
    {
        return __('members.approvals.title');
    }

    public function getSubheading(): string
    {
        $waiting = ApprovalResource::getEloquentQuery()->count();
        $text = trans_choice('members.approvals.waiting', $waiting, ['count' => number_format($waiting)]);

        if (MemberList::query()->where('status', MemberListStatus::Active)->exists()) {
            // The dashboard's "Matched your list on their own" (MembershipCounts): confirmed by the list, no person deciding.
            $matched = Member::query()->whereIn('status', [MemberStatus::Verified, MemberStatus::Retired])
                ->where('verified_method', VerificationMethod::ListMatch)->whereNull('verified_by_user_id')->count();
            $text .= ' '.trans_choice('members.approvals.matched', $matched, ['count' => number_format($matched)]);
        }

        return $text;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('members::panels.union.approvals-banner')->viewData(['days' => self::keepDays()]),
            EmbeddedTable::make(),
        ]);
    }

    public static function keepDays(): int
    {
        $days = setting('members.verification.payslip_retention_days');

        return is_int($days) && $days > 0 ? $days : 30;
    }
}
