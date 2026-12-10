<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\Home;

beforeEach(function () {
    Notification::fake();
});

function homePartner(string $status = 'draft'): Partner
{
    $partner = test()->partner(['trading_name' => 'GreenCross Pharmacy'], $status);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner;
}

function homeRow(Partner $partner, string $key, array $values): void
{
    PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', $key)->sole()->forceFill($values)->save();
}

function homeUrl(Partner $partner): string
{
    return '/partner/'.$partner->ulid;
}

it('shows the checklist groups, tasks, reasons, minutes, badges and progress from the Standard set', function () {
    $this->handleEveryTask();
    $this->requirementSet([['key' => 'extra_question', 'blocking' => false, 'label' => ['en' => 'Anything else?'], 'why' => ['en' => 'Tell us more.']]]);
    $partner = homePartner();
    homeRow($partner, 'business_details', ['status' => RequirementStatus::Submitted]);
    $this->asPartnerUser($partner);

    $this->get(homeUrl($partner))->assertOk()
        ->assertSee('Get ready to go live')
        ->assertSee('Your progress is saved. You can come back at any time.')
        ->assertSee('1 of 10 done')
        ->assertSee('About 35 minutes left')
        ->assertSeeInOrder(['Your business', 'Business details', 'Business owner or director', 'Tax number (TIN)', 'Proof', 'CAC registration', 'Brand and locations', 'Agreement', 'Partner agreement'])
        ->assertSee('Anything else?')
        ->assertSee('Tell us more.')
        ->assertSee('So we know who is responsible for the account.')
        ->assertSee('About 1 minute')
        ->assertSee('About 8 minutes')
        ->assertSee('Needed to go live')
        ->assertSee('Optional')
        ->assertSee('(done)')
        ->assertSee('(to do)')
        ->assertSee('Change')
        ->assertSee('Start')
        ->assertSee('data-help="partners.portal.checklist"', false);
});

it('says a task without a page is not available yet', function () {
    $partner = homePartner();
    $this->asPartnerUser($partner);

    $this->get(homeUrl($partner))->assertOk()
        ->assertSee('Not available yet')
        ->assertSee('href="'.url(homeUrl($partner).'/tasks/business_details').'"', false);
});

it('tells the partner to contact us about a needed task whose type has no handler, and blocks sending', function () {
    $this->app->instance(Modules\Partners\Checklist\TaskHandlers::class, new Modules\Partners\Checklist\TaskHandlers);
    $this->handleEveryTask(array_values(array_filter(
        Modules\Partners\Enums\RequirementType::cases(),
        fn ($type) => $type !== Modules\Partners\Enums\RequirementType::Locations,
    )));
    $partner = homePartner();
    foreach (['business_details', 'owner', 'tax_number', 'cac', 'brand', 'agreement'] as $key) {
        homeRow($partner, $key, ['status' => RequirementStatus::Passed]);
    }
    $this->markTaskDone($partner, 'first_deal');
    $this->asPartnerUser($partner);

    $this->get(homeUrl($partner))->assertOk()
        ->assertSee('Not available yet. Contact us to finish this.')
        ->assertSee('1 task is still needed: Locations and opening hours.')
        ->assertDontSee('Every needed task is done.');
});

it('keeps Send for review unavailable with the reason and the needed tasks named', function () {
    $partner = homePartner();
    $this->markTaskDone($partner, 'first_deal');
    $this->asPartnerUser($partner);

    $html = (string) $this->get(homeUrl($partner))->assertOk()
        ->assertSee('6 tasks are still needed: Business details, Business owner or director, Tax number (TIN), CAC registration, Logo and description, Locations and opening hours.')
        ->assertSee('You can send once every needed task is done. We review within 2 working days.')
        ->getContent();
    expect($html)->toMatch('/<button[^>]*aria-disabled="true"[^>]*aria-describedby="send-why"|<button[^>]*aria-describedby="send-why"[^>]*aria-disabled="true"/');

    Livewire::test(Home::class)->call('submit')->assertHasErrors(['checklist']);
    expect($partner->refresh()->status)->toBe(PartnerStatus::Draft);
});

it('blocks sending while a needed field, question or training task is undone, with the real task pages', function () {
    $this->requirementSet([
        ['key' => 'delivers', 'rules' => ['kind' => 'yes_no'], 'label' => ['en' => 'Do you deliver?']],
        ['key' => 'basics', 'type' => 'training', 'rules' => ['url' => 'https://help.example.test/basics'], 'label' => ['en' => 'How deals work']],
    ]);
    $partner = homePartner();
    $this->asPartnerUser($partner);
    homeRow($partner, 'business_details', ['status' => RequirementStatus::Submitted]);
    homeRow($partner, 'owner', ['status' => RequirementStatus::Submitted]);
    $this->markTaskDone($partner, 'first_deal');
    homeRow($partner, 'tax_number', ['status' => RequirementStatus::Passed]);
    homeRow($partner, 'cac', ['status' => RequirementStatus::Submitted]);
    homeRow($partner, 'brand', ['status' => RequirementStatus::Passed]);
    homeRow($partner, 'locations', ['status' => RequirementStatus::Passed]);

    Livewire::test(Home::class)->call('submit')->assertHasErrors(['checklist']);
    expect($partner->refresh()->status)->toBe(PartnerStatus::Draft);

    homeRow($partner, 'delivers', ['status' => RequirementStatus::Submitted]);
    Livewire::test(Home::class)->call('submit')->assertHasErrors(['checklist']);

    homeRow($partner, 'basics', ['status' => RequirementStatus::Passed]);
    Livewire::test(Home::class)->call('submit')->assertHasNoErrors();
    expect($partner->refresh()->status)->toBe(PartnerStatus::Submitted);
});

it('sends for review once every needed task is done, then shows the review card and no actions', function () {
    Carbon::setTestNow(Carbon::parse('2027-01-08 10:00', 'Africa/Lagos'));
    $partner = homePartner();
    homeRow($partner, 'business_details', ['status' => RequirementStatus::Submitted]);
    homeRow($partner, 'owner', ['status' => RequirementStatus::Submitted]);
    $this->markTaskDone($partner, 'first_deal');
    homeRow($partner, 'tax_number', ['status' => RequirementStatus::Passed]);
    homeRow($partner, 'cac', ['status' => RequirementStatus::Submitted]);
    homeRow($partner, 'brand', ['status' => RequirementStatus::Passed]);
    homeRow($partner, 'locations', ['status' => RequirementStatus::Passed]);
    $this->asPartnerUser($partner);

    $html = (string) $this->get(homeUrl($partner))->assertOk()->getContent();
    expect($html)->toContain('wire:click="submit"')->not->toContain('aria-disabled="true" aria-describedby="send-why"');

    Livewire::test(Home::class)->call('submit')->assertHasNoErrors();
    expect($partner->refresh()->status)->toBe(PartnerStatus::Submitted);

    $this->get(homeUrl($partner))->assertOk()
        ->assertSee("Thanks. We'll review your application within 2 working days.")
        ->assertSee("We'll review this by Tuesday 12 Jan.")
        ->assertDontSee('Get ready to go live')
        ->assertDontSee('wire:click="submit"', false)
        ->assertDontSee('>Start<', false)
        ->assertDontSee('>Change<', false)
        ->assertSee('Business details');
});

it('shows a due date and the notes and work of our team', function () {
    $partner = homePartner();
    homeRow($partner, 'owner', ['due_at' => Carbon::parse('2027-02-15 12:00'), 'note' => 'Use the name on the CAC form.']);
    homeRow($partner, 'business_details', ['status' => RequirementStatus::Passed, 'completed_by_user_id' => $this->staff()->id]);
    $this->asPartnerUser($partner);

    $this->get(homeUrl($partner))->assertOk()
        ->assertSee('Needed by 15 Feb 2027')
        ->assertSee('Use the name on the CAC form.')
        ->assertSee('Our team filled this in. Check it is right.');
});

it('builds Home in a few queries', function () {
    $partner = homePartner();
    $this->asPartnerUser($partner);
    $this->get(homeUrl($partner))->assertOk();

    $this->assertQueryCountBelow(15, fn () => $this->get(homeUrl($partner))->assertOk());
});
