<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Carbon\CarbonImmutable;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;

/**
 * Partner agreement versions and partners with a checklist (S4.23): versions
 * are written straight to the table (published unless asked otherwise).
 */
trait PartnerAgreements
{
    /**
     * @param  array<string, string>  $changes
     */
    protected function partnerAgreement(
        string $version = '1.0',
        ?CarbonImmutable $at = null,
        bool $resign = true,
        array $changes = [],
        bool $published = true,
        string $summary = 'You offer members the deals you publish. We send members to you and never charge members to use their card.',
        string $type = 'partner',
        ?string $body = null,
    ): Agreement {
        $agreement = new Agreement;
        $agreement->forceFill([
            'type' => $type,
            'version' => $version,
            'summary' => ['en' => $summary],
            'body' => ['en' => $body ?? "## 1. Deals\nYou honour the deals you publish.\n\n## 2. Leaving\nEither side can leave with 30 days' notice."],
            'changes' => $changes,
            // The datetime cast drops the offset: save in the app's time zone.
            'effective_at' => ($at ?? CarbonImmutable::now()->subDay())->setTimezone((string) config('app.timezone')),
            'requires_resign' => $resign,
            'published_at' => $published ? CarbonImmutable::now() : null,
        ])->save();

        return $agreement->refresh();
    }

    /**
     * A partner with its checklist rows (the Standard set holds the agreement task).
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function agreementPartner(array $attributes = [], string $status = 'draft'): Partner
    {
        $partner = $this->partner(['trading_name' => 'GreenCross Pharmacy', 'legal_name' => 'GreenCross Pharmacy Limited', ...$attributes], $status);
        app(SyncPartnerRequirements::class)->handle($partner);

        return $partner->refresh();
    }

    protected function agreementRow(Partner $partner): PartnerRequirement
    {
        return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'agreement')->firstOrFail();
    }
}
