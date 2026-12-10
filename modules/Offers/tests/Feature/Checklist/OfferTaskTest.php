<?php

declare(strict_types=1);

use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Notification;
use Modules\Offers\Actions\SendOfferForReview;
use Modules\Offers\Listeners\SendDraftsWithApplication;
use Modules\Offers\Panels\Partner\Resources\OfferResource;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Events\PartnerSubmitted;
use Modules\Partners\Models\PartnerRequirement;

beforeEach(function () {
    Notification::fake();
});

it('blocks Send for review until a deal is sent, and links to the builder', function () {
    $partner = $this->partner();
    $owner = $this->partnerUser($partner);
    app(SyncPartnerRequirements::class)->handle($partner);
    PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', '!=', 'first_deal')->update(['status' => 'passed']);
    $draft = $this->offer($partner, ['exclusions' => ['en' => 'Prescriptions']], 'draft');

    $task = Checklist::for($partner)->find('first_deal');
    expect($task->status)->toBe(RequirementStatus::Missing)
        ->and($task->url)->toBe(OfferResource::getUrl('build', ['record' => $draft], panel: 'partner', tenant: $partner))
        ->and(Checklist::for($partner)->canSubmit())->toBeFalse();

    app(SendOfferForReview::class)->handle($owner, $draft);

    expect($draft->refresh()->meta['with_application'])->toBeTrue()
        ->and(Checklist::for($partner)->find('first_deal')->status)->toBe(RequirementStatus::Passed)
        ->and(Checklist::for($partner)->canSubmit())->toBeTrue();
});

it('sends passing drafts with the application', function () {
    $partner = $this->partner();
    $passing = $this->offer($partner, ['exclusions' => ['en' => 'Prescriptions']], 'draft');
    $failing = $this->offer($partner, ['discount_bps' => 100], 'draft');

    expect(app(ModuleRegistry::class)->get('Offers')->events[PartnerSubmitted::class] ?? [])->toBe([SendDraftsWithApplication::class]);
    app(SendDraftsWithApplication::class)->handle(new PartnerSubmitted($partner->id));

    expect($passing->refresh()->status->value)->toBe('in_review')
        ->and($passing->meta['with_application'])->toBeTrue()
        ->and($failing->refresh()->status->value)->toBe('draft');
});
