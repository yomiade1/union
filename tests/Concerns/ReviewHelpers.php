<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Carbon\CarbonImmutable;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\SubmitPartnerForReview;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Agreements\Agreements;
use Modules\Partners\Enums\AgreementType;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Models\PartnerRequirement;

/**
 * Partners waiting for review and the staff who review them (S5.01).
 */
trait ReviewHelpers
{
    /**
     * A partner sent for review through SubmitPartnerForReview, so its review round is open:
     * every checklist task passed, the partner agreement in force signed by its owner.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function submittedPartner(array $attributes = []): Partner
    {
        $this->handleEveryTask();
        $partner = $this->partner($attributes);
        $owner = $this->partnerUser($partner);
        app(SyncPartnerRequirements::class)->handle($partner);
        PartnerRequirement::query()->where('partner_id', $partner->id)->update(['status' => RequirementStatus::Passed->value]);

        $agreements = app(Agreements::class);
        $agreement = $agreements->current(AgreementType::Partner);
        if ($agreement === null) {
            $agreement = new Agreement;
            $agreement->forceFill([
                'type' => AgreementType::Partner->value,
                'version' => '1.0',
                'summary' => ['en' => 'You honour the deals you publish.'],
                'body' => ['en' => "## 1. Deals\nYou honour the deals you publish."],
                'changes' => [],
                'effective_at' => CarbonImmutable::now()->subDays(30)->setTimezone((string) config('app.timezone')),
                'requires_resign' => true,
                'published_at' => CarbonImmutable::now()->subDays(30),
            ])->save();
        }
        (new AgreementAcceptance)->forceFill([
            'agreement_id' => $agreement->id,
            'acceptor_type' => $partner->getMorphClass(),
            'acceptor_id' => $partner->id,
            'user_id' => $owner->id,
            'signed_name' => 'Adebayo Okafor',
            'locale' => 'en',
            'summary_hash' => str_repeat('a', 64),
        ])->save();

        app(SubmitPartnerForReview::class)->handle($owner, $partner);

        return $partner->refresh();
    }

    /**
     * A live partner (S5.05): approved straight in the database, with one open location in Lagos
     * (Ikeja) open on weekdays 08:00 to 18:00.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function livePartner(array $attributes = []): Partner
    {
        $partner = $this->partner($attributes, 'live');
        $partner->forceFill(['went_live_at' => CarbonImmutable::now()->subDays(7), 'submitted_at' => CarbonImmutable::now()->subDays(9)])->save();
        $hours = [];
        foreach (['mon', 'tue', 'wed', 'thu', 'fri'] as $day) {
            $hours[$day] = [['08:00', '18:00']];
        }
        PartnerLocation::factory()->create([
            'partner_id' => $partner->id,
            'name' => $partner->trading_name.' Ikeja',
            'state' => 'LA',
            'lga' => 'Ikeja',
            'lat' => 6.6018,
            'lng' => 3.3515,
            'hours' => $hours,
        ]);

        return $partner->refresh();
    }

    /**
     * Signs in as platform staff who review partners.
     *
     * @param  list<string>  $permissions
     */
    protected function asReviewer(array $permissions = ['core.admin.access', 'partners.partners.view', 'partners.applications.review', 'partners.reviews.decide']): User
    {
        return $this->asStaff($permissions);
    }
}
