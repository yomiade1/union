<?php

declare(strict_types=1);

namespace Modules\Partners\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\AssignReview;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Notifications\ReviewDueSoon;
use Modules\Partners\Notifications\ReviewOverdue;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Every 15 minutes (S5.03): open assigned rounds due within
 * partners.review.warn_hours and never reminded tell their reviewer once
 * (ReviewDueSoon); open rounds past their due time and not reminded since tell
 * the staff who assign reviews once (ReviewOverdue). reminded_at records each.
 * Logs counts only.
 */
final class RemindDueReviews implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function __construct()
    {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $now = Carbon::now();
        $hours = setting('partners.review.warn_hours');
        $warn = $now->copy()->addHours(is_int($hours) ? $hours : 4);

        $soon = 0;
        PartnerReview::query()->withoutGlobalScopes()->with(['partner.type', 'reviewer'])
            ->where('status', ReviewStatus::Open)->whereNotNull('reviewer_id')->whereNull('reminded_at')
            ->where('sla_due_at', '>', $now)->where('sla_due_at', '<=', $warn)
            ->orderBy('id')
            ->each(function (PartnerReview $review) use ($now, &$soon): void {
                if ($review->reviewer !== null && $review->partner !== null) {
                    $review->reviewer->notify(new ReviewDueSoon($review->ulid, $review->partner->trading_name,
                        $review->partner->type?->label() ?? '', $review->sla_due_at->toIso8601String()));
                    $soon++;
                }
                $review->forceFill(['reminded_at' => $now])->save();
            });

        $overdue = 0;
        $assigners = null;
        PartnerReview::query()->withoutGlobalScopes()->with('partner.type')
            ->where('status', ReviewStatus::Open)->where('sla_due_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhereColumn('reminded_at', '<', 'sla_due_at'))
            ->orderBy('id')
            ->each(function (PartnerReview $review) use ($now, &$overdue, &$assigners): void {
                $assigners ??= self::assigners();
                if ($review->partner !== null && $assigners !== []) {
                    Notification::send($assigners, new ReviewOverdue($review->ulid, $review->partner->trading_name,
                        $review->partner->type?->label() ?? '', $review->sla_due_at->toIso8601String()));
                    $overdue++;
                }
                $review->forceFill(['reminded_at' => $now])->save();
            });

        Log::info('partners.reviews.reminded', ['due_soon' => $soon, 'overdue' => $overdue]);
    }

    /**
     * @return list<User>
     */
    private static function assigners(): array
    {
        try {
            return array_values(User::permission(AssignReview::PERMISSION)
                ->where('type', UserType::Staff)->where('status', UserStatus::Active)->get()->all());
        } catch (PermissionDoesNotExist) {
            return [];
        }
    }
}
