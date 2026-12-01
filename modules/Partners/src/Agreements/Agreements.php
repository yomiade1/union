<?php

declare(strict_types=1);

namespace Modules\Partners\Agreements;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Modules\Partners\Enums\AgreementType;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;

/**
 * Reads agreement versions (S4.22, ADR-042). The version in force is the
 * published one with the latest start date not after the moment asked; the
 * upcoming one is the published version starting soonest after now.
 */
final class Agreements
{
    public function current(AgreementType $type, ?CarbonImmutable $at = null): ?Agreement
    {
        return Agreement::query()
            ->where('type', $type->value)
            ->whereNotNull('published_at')
            ->where('effective_at', '<=', $at ?? CarbonImmutable::now())
            ->orderByDesc('effective_at')->orderByDesc('id')
            ->first();
    }

    public function upcoming(AgreementType $type): ?Agreement
    {
        return Agreement::query()
            ->where('type', $type->value)
            ->whereNotNull('published_at')
            ->where('effective_at', '>', CarbonImmutable::now())
            ->orderBy('effective_at')->orderBy('id')
            ->first();
    }

    public function signedBy(Model $acceptor, Agreement $agreement): ?AgreementAcceptance
    {
        return AgreementAcceptance::query()
            ->where('agreement_id', $agreement->id)
            ->where('acceptor_type', $acceptor->getMorphClass())
            ->where('acceptor_id', $acceptor->getKey())
            ->first();
    }

    /**
     * Whether anyone signed a published version of the type other than $except.
     */
    public function signedEarlier(AgreementType $type, Agreement $except): bool
    {
        return AgreementAcceptance::query()
            ->whereIn('agreement_id', Agreement::query()->select('id')
                ->where('type', $type->value)->whereNotNull('published_at')->whereKeyNot($except->id))
            ->exists();
    }
}
