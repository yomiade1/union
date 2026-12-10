<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Modules\Offers\Events\OfferPublished;
use Modules\Offers\Events\OfferStopped;
use Modules\Offers\Jobs\EndDueDeals;
use Modules\Offers\Jobs\GoLiveScheduledDeals;

it('starts scheduled deals and ends due deals on time, and changes nothing when run again', function () {
    Event::fake([OfferPublished::class, OfferStopped::class]);
    $partner = $this->livePartner();
    $starting = $this->offer($partner, ['starts_at' => now()->subMinute()], 'scheduled');
    $notYet = $this->offer($partner, ['starts_at' => now()->addHour()], 'scheduled');
    $ending = $this->offer($partner, ['starts_at' => now()->subDays(5), 'ends_at' => now()->subMinute()]);
    $running = $this->offer($partner, ['ends_at' => now()->addDay()]);

    foreach ([1, 2] as $run) {
        (new GoLiveScheduledDeals)->handle(app(Modules\Core\Audit\Audit::class));
        (new EndDueDeals)->handle(app(Modules\Core\Audit\Audit::class));
    }

    expect($starting->refresh()->status->value)->toBe('live')
        ->and($notYet->refresh()->status->value)->toBe('scheduled')
        ->and($ending->refresh()->status->value)->toBe('ended')
        ->and($running->refresh()->status->value)->toBe('live');
    Event::assertDispatchedTimes(OfferPublished::class, 1);
    Event::assertDispatchedTimes(OfferStopped::class, 1);
});
