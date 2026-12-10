<?php

declare(strict_types=1);

use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Checklist\Checklist;
use Modules\Partners\Enums\RequirementGroup;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;

function checklistPartner(array $attributes = []): Partner
{
    $partner = test()->partner($attributes);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner;
}

function setRow(Partner $partner, string $key, array $values): void
{
    PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', $key)->sole()->forceFill($values)->save();
}

it('groups the tasks in checklist order with their labels and reasons', function () {
    $this->handleEveryTask();
    $checklist = Checklist::for(checklistPartner());

    expect(array_map(fn ($g) => $g->group, $checklist->groups))->toBe([RequirementGroup::Business, RequirementGroup::Proof, RequirementGroup::Brand, RequirementGroup::Deal, RequirementGroup::Team, RequirementGroup::Agreement])
        ->and($checklist->groups[0]->label)->toBe('Your business')
        ->and(array_map(fn ($t) => $t->key, $checklist->groups[0]->tasks))->toBe(['business_details', 'owner', 'tax_number']);

    $task = $checklist->groups[0]->tasks[0];
    expect($task->label)->toBe('Business details')
        ->and($task->why)->toBe('We filled these in from your CAC number. Check they are right.')
        ->and($task->minutes)->toBe(3)
        ->and($task->blocking)->toBeTrue()
        ->and($task->status)->toBe(RequirementStatus::Missing)
        ->and($task->done)->toBeFalse()
        ->and($task->url)->toBe('/tasks/business_details')
        ->and($task->byStaff)->toBeFalse();
});

it('counts done, total and minutes left', function () {
    $this->handleEveryTask();
    $partner = checklistPartner();
    setRow($partner, 'business_details', ['status' => RequirementStatus::Submitted]);
    setRow($partner, 'owner', ['status' => RequirementStatus::Passed, 'completed_by_user_id' => $this->staff()->id]);
    setRow($partner, 'tax_number', ['status' => RequirementStatus::Waived]);
    setRow($partner, 'cac', ['status' => RequirementStatus::Failed]);

    $checklist = Checklist::for($partner);

    // Standard minutes: 3 + 1 + 1 + 2 + 3 + 5 + 10 + 3 + 8 = 36 (invite_staff since S5.08, first_deal since S5.12); done: 3 + 1 + 1.
    expect($checklist->done())->toBe(3)
        ->and($checklist->total())->toBe(9)
        ->and($checklist->minutesLeft())->toBe(31)
        ->and($checklist->groups[0]->tasks[1]->byStaff)->toBeTrue();
});

it('leaves optional and not-yet-due tasks out of the blocking list', function () {
    $this->handleEveryTask();
    $this->requirementSet([['key' => 'extra_question', 'blocking' => false, 'label' => ['en' => 'Anything else?']]]);
    $partner = checklistPartner();
    $this->markTaskDone($partner, 'first_deal');
    setRow($partner, 'agreement', ['due_at' => now()->addDays(10)]);
    foreach (['business_details', 'owner', 'tax_number', 'cac'] as $key) {
        setRow($partner, $key, ['status' => RequirementStatus::Passed]);
    }

    $checklist = Checklist::for($partner);

    expect(array_map(fn ($t) => $t->key, $checklist->blockingLeft()))->toBe(['brand', 'locations'])
        ->and($checklist->canSubmit())->toBeFalse();

    setRow($partner, 'brand', ['status' => RequirementStatus::Passed]);
    setRow($partner, 'locations', ['status' => RequirementStatus::Passed]);
    expect(Checklist::for($partner)->canSubmit())->toBeTrue();
});

it('fails closed: a needed task whose type has no handler has no URL and blocks Send for review', function () {
    // Every requirement type has a handler: a fresh registry without one (locations) stands in for a type whose
    // handler is missing. The task must block, not pass silently.
    $this->app->instance(Modules\Partners\Checklist\TaskHandlers::class, new Modules\Partners\Checklist\TaskHandlers);
    $this->handleEveryTask(array_values(array_filter(
        Modules\Partners\Enums\RequirementType::cases(),
        fn ($type) => $type !== Modules\Partners\Enums\RequirementType::Locations,
    )));
    $partner = checklistPartner();
    foreach (['business_details', 'owner', 'tax_number', 'cac', 'brand', 'agreement'] as $key) {
        setRow($partner, $key, ['status' => RequirementStatus::Passed]);
    }
    $this->markTaskDone($partner, 'first_deal');

    $checklist = Checklist::for($partner);
    $locations = $checklist->find('locations');

    expect($locations->url)->toBeNull()
        ->and($locations->handled)->toBeFalse()
        ->and($locations->blocksNow())->toBeTrue()
        ->and(array_map(fn ($t) => $t->key, $checklist->blockingLeft()))->toBe(['locations'])
        ->and($checklist->canSubmit())->toBeFalse();

    expect(fn () => app(Modules\Partners\Actions\SubmitPartnerForReview::class)->handle($this->partnerUser($partner), $partner))
        ->toThrow(Illuminate\Validation\ValidationException::class);
});

it('cannot be sent once the partner is no longer editable', function () {
    $partner = checklistPartner();
    $partner->forceFill(['status' => 'submitted'])->save();

    expect(Checklist::for($partner)->canSubmit())->toBeFalse();
});

it('builds the checklist in a few queries', function () {
    $this->handleEveryTask();
    $partner = checklistPartner();

    $this->assertQueryCountBelow(6, fn () => Checklist::for($partner));
});
