<?php

declare(strict_types=1);

namespace Modules\Partners\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Partners\Checklist\Handlers\AgreementTask;
use Modules\Partners\Enums\AgreementType;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Brings agreement tasks up to date (S4.23, ADR-042) for every partner that
 * signed any version of the type, 200 at a time: after a version is published
 * (PublishAgreement, after commit) and daily at 00:20 Lagos, so a version that
 * comes into force updates the tasks on that day. Partners that never signed
 * need nothing: their task is to do already.
 */
final class ResyncAgreementTasks implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const int CHUNK = 200;

    public int $timeout = 900;

    public function __construct(public readonly string $type = AgreementType::Partner->value)
    {
        $this->onQueue('bulk');
    }

    public function uniqueId(): string
    {
        return $this->type;
    }

    public function handle(): void
    {
        $handler = new AgreementTask;

        Partner::query()->withoutGlobalScope(PartnerScope::class)
            ->whereIn('id', AgreementAcceptance::query()->select('acceptor_id')
                ->where('acceptor_type', (new Partner)->getMorphClass())
                ->whereIn('agreement_id', Agreement::query()->select('id')->where('type', $this->type)))
            ->chunkById(self::CHUNK, function (Collection $partners) use ($handler): void {
                foreach ($partners as $partner) {
                    $handler->refreshPartner($partner);
                }
            });
    }
}
