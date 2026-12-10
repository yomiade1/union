<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Database\Factories\PartnerFactory;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Models\RequirementSetRevision;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource\Pages\CreateRequirementSet;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource\Pages\EditRequirementSet;
use Modules\Partners\Panels\Admin\Resources\RequirementSetResource\RelationManagers\RequirementsRelationManager;
use Modules\Partners\Requirements\RequirementResolver;

beforeEach(function () {
    // Every partner type and category, so the checkbox lists have their options.
    PartnerFactory::term('partner_type', 'local_business');
});

function asRequirementsManager(): Modules\Identity\Models\User
{
    return test()->asStaff(['partners.requirements.manage']);
}

function requirementsTable(RequirementSet $set): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::test(RequirementsRelationManager::class, ['ownerRecord' => $set, 'pageClass' => EditRequirementSet::class]);
}

/**
 * The requirement form as staff fill it: a document, unless told otherwise.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function requirementForm(array $overrides = []): array
{
    return [
        'key' => 'hmo_licence',
        'type' => 'document',
        'group' => 'proof',
        'label' => ['en' => 'NHIA accreditation'],
        'why' => ['en' => 'HMOs must be accredited by the NHIA.'],
        'minutes' => 3,
        'blocking' => true,
        'waivable' => false,
        'expires' => true,
        'sort' => 5,
        'rule_formats' => ['pdf', 'png'],
        'rule_max_mb' => 5,
        ...$overrides,
    ];
}

it('lists requirement sets for staff with partners.requirements.manage, and refuses others', function () {
    $this->asStaff(['partners.partners.view']);
    $this->get(RequirementSetResource::getUrl('index'))->assertForbidden();

    asRequirementsManager();
    $this->get(RequirementSetResource::getUrl('index'))->assertOk()
        ->assertSee('data-help="partners.admin.requirements"', false)
        ->assertSee('Requirements')
        ->assertSeeInOrder(['Group buy suppliers', 'Regulated businesses', 'Standard'])
        ->assertSee('Everyone')
        ->assertSee('Regulated business')
        ->assertSee('Active');
});

it('creates a set for HMOs whose new document requirement applies to new HMO partners at once', function () {
    asRequirementsManager();

    $this->get(RequirementSetResource::getUrl('create'))->assertOk()
        ->assertSee('Applies to')
        ->assertSee('Health insurance (HMO)')
        ->assertSee('Higher numbers win when two sets ask for the same thing.');

    Livewire::test(CreateRequirementSet::class)
        ->fillForm([
            'name' => 'HMOs',
            'description' => 'Extra proof for health insurers.',
            'types' => [],
            'tiers' => [],
            'categories' => ['health_insurance'],
            'states' => [],
            'priority' => 120,
            'active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $set = RequirementSet::query()->where('name', 'HMOs')->sole();
    expect($set->applies_to)->toEqual(['types' => [], 'tiers' => [], 'categories' => ['health_insurance'], 'states' => []])
        ->and($set->priority)->toBe(120)
        ->and($set->version)->toBe(1);

    requirementsTable($set)
        ->callAction(TestAction::make('create')->table(), data: requirementForm())
        ->assertHasNoActionErrors();

    $requirement = Requirement::query()->where('key', 'hmo_licence')->sole();
    expect($requirement->type)->toBe(RequirementType::Document)
        ->and($requirement->blocking)->toBeTrue()
        ->and($requirement->expires)->toBeTrue()
        ->and($requirement->label)->toBe(['en' => 'NHIA accreditation'])
        ->and($requirement->rules)->toEqual(['formats' => ['pdf', 'png'], 'max_mb' => 5])
        ->and($set->refresh()->version)->toBe(2)
        ->and(AuditEntry::query()->where('action', 'partners.requirement.saved')->exists())->toBeTrue();

    $hmo = $this->partner(['category' => 'health_insurance']);
    $pharmacy = $this->partner(['category' => 'pharmacy']);
    $resolver = app(RequirementResolver::class);

    expect(array_column(array_map(fn ($r): array => ['key' => $r->key], $resolver->for($hmo)), 'key'))->toContain('hmo_licence', 'business_details')
        ->and(array_column(array_map(fn ($r): array => ['key' => $r->key], $resolver->for($pharmacy)), 'key'))->not->toContain('hmo_licence');
});

it('shows a summary of who a set applies to', function () {
    $set = $this->requirementSet([], ['types' => ['regulated'], 'states' => ['LA']], 110);
    $set->forceFill(['name' => 'Lagos regulated'])->save();

    expect(RequirementSetResource::appliesToSummary($set->applies_to))->toBe('Regulated business · Lagos')
        ->and(RequirementSetResource::appliesToSummary(['types' => [], 'tiers' => [], 'categories' => [], 'states' => []]))->toBe('Everyone');
});

it('edits a set through SaveRequirementSet and bumps the version', function () {
    asRequirementsManager();
    $set = RequirementSet::query()->where('name', 'Regulated businesses')->sole();

    Livewire::test(EditRequirementSet::class, ['record' => $set->ulid])
        ->assertFormSet(['name' => 'Regulated businesses', 'types' => ['regulated'], 'priority' => 110, 'active' => true])
        ->fillForm(['states' => ['LA', 'FC'], 'active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    $set->refresh();
    expect($set->applies_to['states'])->toEqual(['LA', 'FC'])
        ->and($set->active)->toBeFalse()
        // Version 2 is the default review checklist (S5.02).
        ->and($set->version)->toBe(3)
        ->and(AuditEntry::query()->where('action', 'partners.requirement_set.saved')->exists())->toBeTrue();
});

it('shows the error from the action on the form field', function () {
    asRequirementsManager();

    Livewire::test(CreateRequirementSet::class)
        ->fillForm(['name' => 'Standard', 'priority' => 100, 'active' => true])
        ->call('create')
        ->assertHasFormErrors(['name']);

    expect(RequirementSet::query()->where('name', 'Standard')->count())->toBe(1);
});

it('edits labels per locale, with English required and other languages optional', function () {
    asRequirementsManager();
    $set = $this->requirementSet([['key' => 'pharmacist', 'label' => ['en' => 'Pharmacist'], 'why' => ['en' => 'By law.']]]);
    $requirement = $set->requirements()->sole();

    requirementsTable($set)
        ->mountAction(TestAction::make('edit')->table($requirement))
        ->assertActionDataSet(['label.en' => 'Pharmacist', 'why.en' => 'By law.'])
        ->fillForm(['label' => ['en' => 'Superintendent pharmacist', 'yo' => 'Oníṣègùn olórí'], 'why' => ['en' => 'Pharmacies need one by law.']])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($requirement->refresh()->label)->toBe(['en' => 'Superintendent pharmacist', 'yo' => 'Oníṣègùn olórí'])
        ->and($requirement->why)->toBe(['en' => 'Pharmacies need one by law.']);

    requirementsTable($set)
        ->callAction(TestAction::make('create')->table(), data: requirementForm(['key' => 'no_label', 'label' => ['en' => '']]))
        ->assertHasActionErrors(['label.en']);
});

it('lets a default requirement keep its built-in English label', function () {
    asRequirementsManager();
    $set = RequirementSet::query()->where('name', 'Standard')->sole();
    $owner = $set->requirements()->where('key', 'owner')->sole();

    requirementsTable($set)
        ->mountAction(TestAction::make('edit')->table($owner))
        ->assertActionDataSet(['label.en' => null])
        ->fillForm(['minutes' => 2])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($owner->refresh()->minutes)->toBe(2)
        ->and($owner->label)->toBe([]);

    requirementsTable($set)->assertSee('Business owner or director');
});

it('shows the rules fields for the chosen type only', function () {
    asRequirementsManager();
    $set = $this->requirementSet([]);

    $table = requirementsTable($set)->mountAction(TestAction::make('create')->table());

    $table->fillForm(['type' => 'document'])
        ->assertFormFieldVisible('rule_formats')->assertFormFieldVisible('rule_max_mb')->assertFormFieldVisible('expires')
        ->assertFormFieldHidden('rule_kind')->assertFormFieldHidden('rule_check')->assertFormFieldHidden('auto_pass');

    $table->fillForm(['type' => 'check'])
        ->assertFormFieldVisible('rule_check')->assertFormFieldVisible('rule_fallback_formats')->assertFormFieldVisible('rule_fallback_max_mb')
        ->assertFormFieldVisible('auto_pass')
        ->assertFormFieldHidden('rule_formats')->assertFormFieldHidden('expires');

    $table->fillForm(['type' => 'question'])
        ->assertFormFieldVisible('rule_kind')->assertFormFieldVisible('rule_max')
        ->assertFormFieldHidden('rule_options');
    $table->fillForm(['type' => 'question', 'rule_kind' => 'select'])->assertFormFieldVisible('rule_options');

    $table->fillForm(['type' => 'field'])->assertFormFieldVisible('rule_fields')->assertFormFieldVisible('rule_required');
    $table->fillForm(['type' => 'training'])->assertFormFieldVisible('rule_url')->assertFormFieldHidden('rule_fields');
    $table->fillForm(['type' => 'locations'])->assertFormFieldVisible('rule_min');
    $table->fillForm(['type' => 'brand'])->assertFormFieldVisible('rule_needs_logo')->assertFormFieldHidden('rule_min');
});

it('saves the rules of each type from their fields', function (string $type, array $fields, array $rules) {
    asRequirementsManager();
    $set = $this->requirementSet([]);

    requirementsTable($set)
        ->callAction(TestAction::make('create')->table(), data: [
            ...requirementForm(['key' => 'new_'.$type, 'type' => $type, 'expires' => false]),
            'rule_formats' => [],
            'rule_max_mb' => null,
            ...$fields,
        ])
        ->assertHasNoActionErrors();

    expect(Requirement::query()->where('key', 'new_'.$type)->sole()->rules)->toEqual($rules);
})->with([
    'field' => ['field', ['rule_fields' => ['legal_name', 'website'], 'rule_required' => ['legal_name']],
        ['fields' => [['field' => 'legal_name', 'required' => true], ['field' => 'website', 'required' => false]]]],
    'question select' => ['question', ['rule_kind' => 'select', 'rule_options' => "Under 100\n100 to 1,000\n\nOver 1,000"],
        ['kind' => 'select', 'options' => ['Under 100', '100 to 1,000', 'Over 1,000']]],
    'question text' => ['question', ['rule_kind' => 'text', 'rule_max' => 300], ['kind' => 'text', 'max' => 300]],
    'training' => ['training', ['rule_url' => 'https://example.test/guide'], ['url' => 'https://example.test/guide']],
    'check' => ['check', ['rule_check' => 'tin', 'rule_fallback_formats' => ['pdf'], 'rule_fallback_max_mb' => 4, 'auto_pass' => true],
        ['check' => 'tin', 'fallback_formats' => ['pdf'], 'fallback_max_mb' => 4]],
    'locations' => ['locations', ['rule_min' => 3], ['min' => 3]],
    'brand' => ['brand', ['rule_needs_logo' => false], ['needs_logo' => false]],
    'agreement' => ['agreement', [], ['agreement_type' => 'partner']],
    'bank account' => ['bank_account', [], []],
]);

it('shows the rules error when a type is missing its settings', function () {
    asRequirementsManager();
    $set = $this->requirementSet([]);

    requirementsTable($set)
        ->callAction(TestAction::make('create')->table(), data: requirementForm(['rule_formats' => []]))
        ->assertHasActionErrors(['rule_formats']);

    expect(Requirement::query()->where('key', 'hmo_licence')->exists())->toBeFalse();
});

it('shows the key and type read-only on edit', function () {
    asRequirementsManager();
    $set = $this->requirementSet([['key' => 'pharmacist']]);
    $requirement = $set->requirements()->sole();

    requirementsTable($set)
        ->mountAction(TestAction::make('edit')->table($requirement))
        ->assertFormFieldDisabled('key')
        ->assertFormFieldDisabled('type')
        ->fillForm(['key' => 'changed', 'type' => 'training'])
        ->callMountedAction();

    expect($requirement->refresh()->key)->toBe('pharmacist')
        ->and($requirement->type)->toBe(RequirementType::Question);
});

it('retires a requirement after a confirmation, then shows it as retired', function () {
    asRequirementsManager();
    $set = $this->requirementSet([['key' => 'pharmacist', 'label' => ['en' => 'Pharmacist']]]);
    $requirement = $set->requirements()->sole();

    requirementsTable($set)
        ->mountAction(TestAction::make('retire')->table($requirement))
        ->assertMountedActionModalSee('Retire Pharmacist? New partners will not be asked for it. Partners who already sent it keep what they sent.')
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($requirement->refresh()->retired_at)->not->toBeNull()
        ->and($set->refresh()->version)->toBe(2);

    requirementsTable($set)
        ->assertSee('Retired')
        ->assertActionHidden(TestAction::make('retire')->table($requirement))
        ->assertActionHidden(TestAction::make('edit')->table($requirement));
});

it('lists versions newest first with each snapshot on the history page', function () {
    $staff = asRequirementsManager();
    $set = RequirementSet::query()->where('name', 'Regulated businesses')->sole();

    requirementsTable($set)
        ->callAction(TestAction::make('create')->table(), data: requirementForm(['key' => 'premises', 'label' => ['en' => 'Premises permit']]))
        ->assertHasNoActionErrors();

    $this->get(RequirementSetResource::getUrl('history', ['record' => $set]))->assertOk()
        ->assertSee('data-help="partners.admin.requirements.history"', false)
        // Version 2 is the default review checklist (S5.02).
        ->assertSeeInOrder(['Version 3', (string) $staff->name, 'Premises permit', 'Business licence', 'Licence is valid and in date', 'Version 2', 'the system', 'Version 1', 'the system', 'Business licence'])
        ->assertSee('Document');

    expect(RequirementSetRevision::query()->where('requirement_set_id', $set->id)->count())->toBe(3);
});

it('renders native selects only, never the JavaScript select', function () {
    asRequirementsManager();
    $set = RequirementSet::query()->where('name', 'Standard')->sole();

    $this->get(RequirementSetResource::getUrl('create'))->assertOk()->assertDontSee('selectFormComponent', false);
    $this->get(RequirementSetResource::getUrl('edit', ['record' => $set]))->assertOk()
        ->assertSee('data-help="partners.admin.requirements.edit"', false)
        ->assertDontSee('selectFormComponent', false);

    requirementsTable($set)
        ->mountAction(TestAction::make('create')->table())
        ->fillForm(['type' => 'check'])
        ->assertSeeHtml('<select')
        ->assertDontSeeHtml('selectFormComponent');
});

it('refuses a requirement change from staff without the permission', function () {
    $this->asStaff(['partners.partners.view']);
    $set = RequirementSet::query()->where('name', 'Standard')->sole();

    $this->get(RequirementSetResource::getUrl('edit', ['record' => $set]))->assertForbidden();
    $this->get(RequirementSetResource::getUrl('history', ['record' => $set]))->assertForbidden();
});

it('runs fewer than 10 queries to list 30 sets', function () {
    foreach (range(1, 27) as $i) {
        $this->requirementSet([['key' => 'a'], ['key' => 'b']], ['categories' => ['pharmacy'], 'states' => ['LA']]);
    }
    asRequirementsManager();
    $this->get(RequirementSetResource::getUrl('index'))->assertOk();

    $this->assertQueryCountBelow(10, fn () => $this->get(RequirementSetResource::getUrl('index'))->assertOk());
});
