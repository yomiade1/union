<?php

declare(strict_types=1);

namespace Modules\Partners\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Modules\Partners\Actions\OpenReviewRound;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Events\PartnerSubmitted;
use Modules\Partners\Models\Partner;

/**
 * A partner sent itself for review (S5.01): open its review round. Skips a
 * partner that is gone or no longer submitted by the time the job runs.
 */
final class OpenReviewOnSubmit implements ShouldQueue, ShouldQueueAfterCommit
{
    public string $queue = 'default';

    public function __construct(private readonly OpenReviewRound $open) {}

    public function handle(PartnerSubmitted $event): void
    {
        $partner = Partner::query()->withoutGlobalScopes()->find($event->partnerId);
        if ($partner === null || $partner->status !== PartnerStatus::Submitted) {
            return;
        }

        $this->open->handle($partner);
    }
}
