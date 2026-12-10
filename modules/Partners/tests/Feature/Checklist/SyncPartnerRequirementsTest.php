<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\Partners\Actions\RetireRequirement;
use Modules\Partners\Actions\SaveRequirement;
use Modules\Partners\Actions\SaveRequirementSet;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Data\RequirementData;
use Modules\Partners\Data\RequirementSetData;
use Modules\Partners\Enums\RequirementGroup;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Jobs\ResyncRequirementSet;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Notifications\RequirementAdded;
use Tests\Concerns\PartnerApplications;

uses(PartnerApplications::class);

const STANDARD_KEYS = ['business_details', 'owner', 'tax_number', 'cac', 'brand', 'locations', 'agreement', 'invite_staff', 'first_deal'];

function syncRows(Partner $partner): array
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->orderBy('requirement_key')->pluck('requirement_key')->all();
}

/**
 * A pharmacy-only set with one blocking question, saved through the actions (so the resync job runs).
 */
function pharmacySetWithQuestion(string $key = 'pharmacist', bool $blocking = true): Requirement
{
    $actor = test()->staff(['core.admin.access', 'partners.requirements.manage']);
    $set = app(SaveRequirementSet::class)->handle($actor, null, new RequirementSetData(
        name: 'Pharmacies '.$key, description: null,
        appliesTo: ['types' => [], 'tiers' => [], 'categories' => ['pharmacy'], 'states' => []],
        priority: 120, active: true,
    ));

    return app(SaveRequirement::class)->handle($actor, $set, null, new RequirementData(
        key: $key, group: RequirementGroup::Proof, type: RequirementType::Question,
        label: ['en' => 'Superintendent pharmacist'], why: ['en' => 'By law.'],
        minutes: 2, blocking: $blocking, waivable: false, autoPass: false, expires: false,
        helpKey: null, rules: ['kind' => 'text'], sort: 0,
    ));
}

it('creates a row for each Standard requirement when a business applies', function () {
    $this->readyForPartnerApplications();

    $this->post(route('partners.apply.store'), $this->partnerApplication())->assertRedirect();

    $partner = Partner::query()->where('trading_name', 'GreenCross Pharmacy')->sole();
    $rows = PartnerRequirement::query()->where('partner_id', $partner->id)->get();
    expect($rows->pluck('requirement_key')->sort()->values()->all())->toBe(collect(STANDARD_KEYS)->sort()->values()->all())
        ->and($rows->every(fn (PartnerRequirement $r): bool => $r->status === RequirementStatus::Missing && $r->applies && $r->due_at === null))->toBeTrue()
        ->and($rows->every(fn (PartnerRequirement $r): bool => $r->requirement_id !== null))->toBeTrue();
});

it('adds a row on resync for a matching partner only', function () {
    $pharmacy = $this->partner(['category' => 'pharmacy']);
    $grocer = $this->partner(['category' => 'groceries']);
    app(SyncPartnerRequirements::class)->handle($pharmacy);
    app(SyncPartnerRequirements::class)->handle($grocer);

    pharmacySetWithQuestion();

    expect(syncRows($pharmacy))->toContain('pharmacist')->toHaveCount(10)
        ->and(syncRows($grocer))->not->toContain('pharmacist')->toHaveCount(9);
});

it('gives a live partner a due date and tells its owners, but not a draft partner', function () {
    Notification::fake();
    $live = $this->partner(['category' => 'pharmacy', 'went_live_at' => now()->subMonth()], 'live');
    $draft = $this->partner(['category' => 'pharmacy']);
    $owner = $this->partnerUser($live);
    $draftOwner = $this->partnerUser($draft);
    PartnerRequirement::query()->delete();
    // Rows made before the new requirement: the live partner had all of them already.
    foreach ([$live, $draft] as $partner) {
        app(SyncPartnerRequirements::class)->handle($partner);
    }
    PartnerRequirement::query()->update(['due_at' => null]);

    $this->travel(1)->minutes();
    pharmacySetWithQuestion();

    $row = PartnerRequirement::query()->where('partner_id', $live->id)->where('requirement_key', 'pharmacist')->sole();
    expect($row->due_at?->toDateString())->toBe(now()->addDays(30)->toDateString())
        ->and(PartnerRequirement::query()->where('partner_id', $draft->id)->where('requirement_key', 'pharmacist')->sole()->due_at)->toBeNull();

    Notification::assertSentTo($owner, RequirementAdded::class, function (RequirementAdded $n) use ($owner): bool {
        $mail = $n->toMail($owner)->render();

        return in_array('Superintendent pharmacist', $n->labels, true) && str_contains((string) $mail, 'Superintendent pharmacist');
    });
    Notification::assertNotSentTo($draftOwner, RequirementAdded::class);
});

it('marks a retired requirement as no longer applying, keeping the row and its value', function () {
    $partner = $this->partner(['category' => 'pharmacy']);
    $requirement = pharmacySetWithQuestion();
    app(SyncPartnerRequirements::class)->handle($partner);
    $row = PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'pharmacist')->sole();
    $row->forceFill(['value' => ['answer' => 'Dr Ngozi Okafor'], 'status' => RequirementStatus::Submitted])->save();

    app(RetireRequirement::class)->handle($this->staff(['core.admin.access', 'partners.requirements.manage']), $requirement);

    $row->refresh();
    expect($row->applies)->toBeFalse()
        ->and($row->value)->toBe(['answer' => 'Dr Ngozi Okafor'])
        ->and($row->status)->toBe(RequirementStatus::Submitted);
});

it('never changes a status, and turns a row back on when it applies again', function () {
    $partner = $this->partner(['category' => 'pharmacy']);
    app(SyncPartnerRequirements::class)->handle($partner);
    $row = PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'owner')->sole();
    $row->forceFill(['status' => RequirementStatus::Passed, 'applies' => false])->save();

    $added = app(SyncPartnerRequirements::class)->handle($partner);

    $row->refresh();
    expect($added)->toBe([])
        ->and($row->status)->toBe(RequirementStatus::Passed)
        ->and($row->applies)->toBeTrue();
});

it('resyncs each set with one unique job on the bulk queue, dispatched by the three actions', function () {
    Modules\Partners\Database\Factories\PartnerFactory::term('partner_category', 'pharmacy');
    Queue::fake();
    $release = fn (int $setId) => Illuminate\Support\Facades\Cache::lock('laravel_unique_job:'.ResyncRequirementSet::class.':'.$setId)->forceRelease();

    // Save set, then save requirement: the second is held back while the first is queued (unique per set).
    $requirement = pharmacySetWithQuestion();
    $setId = $requirement->requirement_set_id;
    Queue::assertPushed(ResyncRequirementSet::class, 1);

    $release($setId);
    app(RetireRequirement::class)->handle($this->staff(['core.admin.access', 'partners.requirements.manage']), $requirement);
    Queue::assertPushed(ResyncRequirementSet::class, 2);

    $release($setId);
    $actor = $this->staff(['core.admin.access', 'partners.requirements.manage']);
    app(SaveRequirement::class)->handle($actor, RequirementSet::query()->findOrFail($setId), null, new RequirementData(
        key: 'second', group: RequirementGroup::Proof, type: RequirementType::Question, label: ['en' => 'Second'], why: [],
        minutes: 2, blocking: true, waivable: false, autoPass: false, expires: false, helpKey: null, rules: ['kind' => 'text'], sort: 1,
    ));
    Queue::assertPushed(ResyncRequirementSet::class, 3);
    Queue::assertPushed(ResyncRequirementSet::class, fn (ResyncRequirementSet $j): bool => $j->setId === $setId && $j->queue === 'bulk');

    $job = new ResyncRequirementSet($setId);
    expect($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->uniqueId())->toBe((string) $setId);
});
