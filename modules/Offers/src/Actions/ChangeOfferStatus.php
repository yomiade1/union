<?php

declare(strict_types=1);

namespace Modules\Offers\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Offers\Checklist\OfferTask;
use Modules\Offers\Enums\OfferStatus;
use Modules\Offers\Events\OfferStopped;
use Modules\Offers\Models\Offer;

/**
 * Pause, resume and end (S5.12): offers.deals.manage at the partner. Pause
 * live → paused, resume paused → live, end live, paused or scheduled → ended
 * (with ended_at). Pause and end fire OfferStopped after the commit. Each is
 * audited. PauseOffer, ResumeOffer and EndOffer are the entry points.
 */
abstract readonly class ChangeOfferStatus
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private OfferTask $task,
    ) {}

    /** @return list<OfferStatus> */
    abstract protected function from(): array;

    abstract protected function to(): OfferStatus;

    abstract protected function action(): string;

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, Offer $offer): void
    {
        $partner = OfferAccess::partner($actor, $offer);

        $this->db->transaction(function () use ($actor, $offer, $partner): void {
            $locked = Offer::query()->withoutGlobalScopes()->whereKey($offer->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, $this->from(), true)) {
                throw new LogicException("The deal cannot go from {$locked->status->value} to {$this->to()->value}.");
            }
            $old = $locked->status;
            $locked->forceFill(['status' => $this->to()] + ($this->to() === OfferStatus::Ended ? ['ended_at' => now()] : []))->save();

            $this->audit->by($actor)->record($this->action(), $locked, before: ['status' => $old->value], after: ['status' => $this->to()->value], meta: [
                'partner' => $partner->ulid,
                'offer' => $locked->ulid,
            ]);
            if (in_array($this->to(), [OfferStatus::Paused, OfferStatus::Ended], true)) {
                DB::afterCommit(fn () => OfferStopped::dispatch($locked->id, $this->to()->value));
            }
        });

        $offer->refresh();
        $this->task->refreshPartner($partner);
    }
}
