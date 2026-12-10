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
use Modules\Offers\Events\OfferPublished;
use Modules\Offers\Models\Offer;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Scheduled deals whose start has come go live (S5.14), every 5 minutes on
 * `bulk`. Safe to run twice: only `scheduled` deals change. Logs the count.
 */
final class GoLiveScheduledDeals implements ShouldQueue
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
        Offer::query()->withoutGlobalScope(PartnerScope::class)->where('status', OfferStatus::Scheduled->value)
            ->where('starts_at', '<=', now())->orderBy('id')->each(function (Offer $offer) use ($audit, &$count): void {
                DB::transaction(function () use ($offer, $audit): void {
                    $offer->forceFill(['status' => OfferStatus::Live, 'went_live_at' => now()])->save();
                    $audit->by('system')->record(OffersAuditAction::OFFER_STARTED, $offer, after: ['status' => 'live'], meta: ['offer' => $offer->ulid]);
                    DB::afterCommit(fn () => OfferPublished::dispatch($offer->id));
                });
                $count++;
            });
        Log::info('offers.scheduled_live', ['count' => $count]);
    }
}
