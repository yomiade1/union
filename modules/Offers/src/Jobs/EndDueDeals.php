<?php

declare(strict_types=1);

namespace Modules\Offers\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Core\Audit\Audit;
use Modules\Offers\Audit\OffersAuditAction;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Events\OfferStopped;
use Modules\Offers\Models\Offer;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Live and paused deals whose end has come end (S5.14), every 5 minutes on
 * `bulk`; fires OfferStopped. Safe to run twice. Logs the count.
 */
final class EndDueDeals implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function __construct()
    {
        $this->onQueue('bulk');
    }

    public function handle(Audit $audit): void
    {
        $count = 0;
        Offer::query()->withoutGlobalScope(PartnerScope::class)
            ->whereIn('status', [OfferStatus::Live->value, OfferStatus::Paused->value, OfferStatus::Scheduled->value])
            ->whereNotNull('ends_at')->where('ends_at', '<=', now())->orderBy('id')->each(function (Offer $offer) use ($audit, &$count): void {
                DB::transaction(function () use ($offer, $audit): void {
                    $offer->forceFill(['status' => OfferStatus::Ended, 'ended_at' => now()])->save();
                    $audit->by('system')->record(OffersAuditAction::OFFER_ENDED, $offer, after: ['status' => 'ended'], meta: ['offer' => $offer->ulid]);
                    DB::afterCommit(fn () => OfferStopped::dispatch($offer->id, OfferStatus::Ended->value));
                });
                $count++;
            });
        Log::info('offers.ended_due', ['count' => $count]);
    }
}
