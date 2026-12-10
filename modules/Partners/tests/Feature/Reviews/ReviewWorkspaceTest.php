<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Partners\Actions\FlagPartner;
use Modules\Partners\Actions\RunCheck;
use Modules\Partners\Actions\SubmitPartnerForReview;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\UploadPartnerDocument;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\ReviewStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Models\ReviewItem;
use Modules\Partners\Panels\Admin\Resources\ReviewResource;
use Modules\Partners\Panels\Admin\Resources\ReviewResource\Pages\ReviewPartner;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 09:00:00', 'Africa/Lagos'));
    Notification::fake();
    Storage::fake('local');
    $this->fakeChecks();
});

/**
 * A partner with a licence document waiting for review, a CAC check, a flag and an open round.
 *
 * @return array{0: Partner, 1: PartnerReview, 2: PartnerRequirement}
 */
function workspacePartner(): array
{
    $t = test();
    $t->requirementSet([['key' => 'licence', 'type' => 'document', 'group' => 'proof', 'rules' => ['formats' => ['pdf'], 'max_mb' => 5], 'label' => ['en' => 'Pharmacy licence']]], priority: 300);
    ReviewItem::factory()->create(['requirement_set_id' => Modules\Partners\Models\RequirementSet::query()->where('name', 'Standard')->value('id'), 'key' => 'stock_seen', 'label' => ['en' => 'Stock seen'], 'help' => ['en' => 'Ask for a photo.'], 'sort' => 9]);
    $t->handleEveryTask();
    $partner = $t->partner(['trading_name' => 'GreenCross Pharmacy', 'tin' => '12345678-0001']);
    $owner = $t->partnerUser($partner);
    app(SyncPartnerRequirements::class)->handle($partner);
    app(FlagPartner::class)->handle($partner, PartnerFlag::DuplicateName, ['score' => 0.8]);
    app(RunCheck::class)->handle($owner, $partner, CheckType::Cac, new CheckInput('RC1234567', name: 'GreenCross Pharmacy'));
    $licence = PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'licence')->sole();
    app(UploadPartnerDocument::class)->handle($owner, $licence, $t->documentUpload('pdf'), null);
    PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', '!=', 'licence')->update(['status' => 'passed']);
    app(SubmitPartnerForReview::class)->handle($owner, $partner);
    $review = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();

    return [$partner->refresh(), $review, $licence->refresh()];
}

it('shows details, flags, checks with scores, tasks, documents, checklist and history', function () {
    $this->asReviewer([...['core.admin.access', 'partners.partners.view', 'partners.applications.review', 'partners.reviews.decide'], 'partners.checks.view']);
    [$partner, $review, $licence] = workspacePartner();
    PartnerReview::factory()->create(['partner_id' => $partner->id, 'round' => 0 + 9, 'status' => 'decided', 'decision' => 'changes_requested', 'decided_at' => now()->subDays(3)]);

    $this->get(ReviewResource::getUrl('review', ['record' => $review]))->assertOk()
        ->assertSee('data-help="partners.admin.review_workspace"', false)
        ->assertSee('GreenCross Pharmacy')
        ->assertSee('Round 1')
        ->assertSee('Name close to another partner')
        ->assertSee('CAC registration')
        ->assertSee('GREENCROSS PHARMACY LIMITED')
        ->assertSee('Pharmacy licence')
        ->assertSee('/admin/partner-documents/'.$licence->ulid, false)
        ->assertSee('Needs a fix')
        ->assertSee('Stock seen')
        ->assertSee('Ask for a photo.')
        ->assertSee('Business is real and matches its CAC record')
        ->assertSee('No deals yet.')
        ->assertSee('Round 9: Changes asked for')
        ->assertSee('partners.partner.submitted')
        ->assertSee('1234•••01')
        ->assertDontSee('12345678-0001');
});

it('shows the partner\'s first deals as members will see them', function () {
    [$partner, $review] = workspacePartner();
    $this->offer($partner, ['title' => ['en' => '15% off all medicines']], 'in_review');
    $this->asReviewer();

    Livewire::test(ReviewPartner::class, ['record' => $review->ulid])
        ->assertSee('15% off all medicines')->assertSee('dealrow', false)->assertDontSee(__('partners.admin.review.no_deals'));
});

it('masks the tax number and hides check answers without partners.checks.view', function () {
    $this->asReviewer();
    [, $review] = workspacePartner();

    $this->get(ReviewResource::getUrl('review', ['record' => $review]))->assertOk()
        ->assertSee('CAC registration')
        ->assertDontSee('GREENCROSS PHARMACY LIMITED')
        ->assertDontSee('12345678-0001');
});

it('keeps the record out of the Livewire snapshot', function () {
    $this->asReviewer();
    [, $review] = workspacePartner();

    $snapshot = json_encode(Livewire::test(ReviewPartner::class, ['record' => $review->ulid])->snapshot['data']);
    expect($snapshot)->not->toContain('contact_email')->not->toContain('12345678')->not->toContain('tin_hash');
});

it('refuses staff without partners.applications.review', function () {
    [, $review] = workspacePartner();
    $this->asStaff(['partners.partners.view']);

    $this->get(ReviewResource::getUrl('review', ['record' => $review]))->assertForbidden();
});

it('renders in a bounded number of queries', function () {
    $this->asReviewer(['core.admin.access', 'partners.partners.view', 'partners.applications.review', 'partners.checks.view']);
    [, $review] = workspacePartner();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->get(ReviewResource::getUrl('review', ['record' => $review]))->assertOk();

    $this->assertQueryCountBelow(40, fn () => $this->get(ReviewResource::getUrl('review', ['record' => $review]))->assertOk());
    expect($review->refresh()->status)->toBe(ReviewStatus::Open);
});
