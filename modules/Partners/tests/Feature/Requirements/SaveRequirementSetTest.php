<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\RetireRequirement;
use Modules\Partners\Actions\SaveRequirement;
use Modules\Partners\Actions\SaveRequirementSet;
use Modules\Partners\Data\RequirementData;
use Modules\Partners\Data\RequirementSetData;
use Modules\Partners\Enums\RequirementGroup;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Models\RequirementSetRevision;

function setData(array $overrides = []): RequirementSetData
{
    return new RequirementSetData(
        name: $overrides['name'] ?? 'Lagos pharmacies',
        description: $overrides['description'] ?? 'Extra checks for pharmacies in Lagos.',
        appliesTo: $overrides['appliesTo'] ?? ['types' => [], 'tiers' => [], 'categories' => ['pharmacy'], 'states' => ['LA']],
        priority: $overrides['priority'] ?? 120,
        active: $overrides['active'] ?? true,
    );
}

function requirementData(RequirementType $type = RequirementType::Question, array $rules = ['kind' => 'text', 'max' => 500], array $overrides = []): RequirementData
{
    return new RequirementData(
        key: $overrides['key'] ?? 'pharmacist',
        group: $overrides['group'] ?? RequirementGroup::Business,
        type: $type,
        label: $overrides['label'] ?? ['en' => 'Superintendent pharmacist'],
        why: $overrides['why'] ?? ['en' => 'Pharmacies need one by law.'],
        minutes: $overrides['minutes'] ?? 2,
        blocking: $overrides['blocking'] ?? true,
        waivable: $overrides['waivable'] ?? false,
        autoPass: $overrides['autoPass'] ?? false,
        expires: $overrides['expires'] ?? false,
        helpKey: $overrides['helpKey'] ?? null,
        rules: $rules,
        sort: $overrides['sort'] ?? 0,
    );
}

function requirementsManager(): Modules\Identity\Models\User
{
    // The partner types and categories that applies_to is checked against.
    Modules\Partners\Database\Factories\PartnerFactory::term('partner_type', 'local_business');

    return test()->staff(['core.admin.access', 'partners.requirements.manage']);
}

it('creates and edits a set, with a version and a revision each time', function () {
    $actor = requirementsManager();

    $set = app(SaveRequirementSet::class)->handle($actor, null, setData());
    expect($set->version)->toBe(1)
        ->and($set->applies_to)->toEqual(['types' => [], 'tiers' => [], 'categories' => ['pharmacy'], 'states' => ['LA']])
        ->and($set->priority)->toBe(120);

    $set = app(SaveRequirementSet::class)->handle($actor, $set, setData(['priority' => 130]));
    expect($set->version)->toBe(2);

    $revisions = RequirementSetRevision::query()->where('requirement_set_id', $set->id)->orderBy('version')->get();
    expect($revisions->pluck('version')->all())->toBe([1, 2])
        ->and($revisions->last()->snapshot['set']['priority'])->toBe(130)
        ->and($revisions->last()->snapshot['requirements'])->toBe([])
        ->and($revisions->last()->changed_by)->toBe($actor->id);
});

it('refuses unknown applies_to values and a taken name', function () {
    $actor = requirementsManager();
    app(SaveRequirementSet::class)->handle($actor, null, setData());

    expect(fn () => app(SaveRequirementSet::class)->handle($actor, null, setData()))->toThrow(ValidationException::class, 'A requirement set with this name already exists');
    expect(fn () => app(SaveRequirementSet::class)->handle($actor, null, setData(['name' => 'B', 'appliesTo' => ['types' => ['casino'], 'tiers' => [], 'categories' => [], 'states' => []]])))
        ->toThrow(ValidationException::class, 'Choose partner types, tiers, categories and states from the lists');
    expect(fn () => app(SaveRequirementSet::class)->handle($actor, null, setData(['name' => 'C', 'appliesTo' => ['types' => [], 'tiers' => ['gold'], 'categories' => [], 'states' => ['XX']]])))
        ->toThrow(ValidationException::class);
});

it('adds a requirement, bumps the version and keeps it in the snapshot', function () {
    $actor = requirementsManager();
    $set = app(SaveRequirementSet::class)->handle($actor, null, setData());

    $requirement = app(SaveRequirement::class)->handle($actor, $set, null, requirementData());

    expect($requirement->key)->toBe('pharmacist')
        ->and($requirement->rules)->toEqual(['kind' => 'text', 'max' => 500])
        ->and($set->refresh()->version)->toBe(2);
    $snapshot = RequirementSetRevision::query()->where('requirement_set_id', $set->id)->where('version', 2)->sole()->snapshot;
    expect($snapshot['requirements'][0]['key'])->toBe('pharmacist');
});

it('validates the rules of each type', function (RequirementType $type, array $rules) {
    $actor = requirementsManager();
    $set = app(SaveRequirementSet::class)->handle($actor, null, setData());

    try {
        app(SaveRequirement::class)->handle($actor, $set, null, requirementData($type, $rules));
        $this->fail('Bad rules were accepted.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('rules');
    }
    expect(Requirement::query()->where('requirement_set_id', $set->id)->count())->toBe(0);
})->with([
    'field: no fields' => [RequirementType::Field, ['fields' => []]],
    'field: seven fields' => [RequirementType::Field, ['fields' => array_fill(0, 7, ['field' => 'website', 'required' => false])]],
    'field: unknown field' => [RequirementType::Field, ['fields' => [['field' => 'bank_pin', 'required' => true]]]],
    'question: unknown kind' => [RequirementType::Question, ['kind' => 'essay']],
    'question: select with one option' => [RequirementType::Question, ['kind' => 'select', 'options' => ['Only']]],
    'question: max too high' => [RequirementType::Question, ['kind' => 'text', 'max' => 5000]],
    'training: http url' => [RequirementType::Training, ['url' => 'http://example.com/video']],
    'document: unknown format' => [RequirementType::Document, ['formats' => ['exe'], 'max_mb' => 5]],
    'document: too big' => [RequirementType::Document, ['formats' => ['pdf'], 'max_mb' => 11]],
    'check: unknown check' => [RequirementType::Check, ['check' => 'bvn', 'fallback_formats' => ['pdf'], 'fallback_max_mb' => 5]],
    'check: no fallback' => [RequirementType::Check, ['check' => 'cac']],
    'bank account: any rule' => [RequirementType::BankAccount, ['x' => 1]],
    'brand: missing needs_logo' => [RequirementType::Brand, []],
    'locations: min 0' => [RequirementType::Locations, ['min' => 0]],
    'agreement: unknown type' => [RequirementType::Agreement, ['agreement_type' => 'union']],
    'unknown rule' => [RequirementType::Locations, ['min' => 1, 'max' => 9]],
]);

it('accepts good rules of each type', function (RequirementType $type, array $rules) {
    $actor = requirementsManager();
    $set = app(SaveRequirementSet::class)->handle($actor, null, setData());

    $requirement = app(SaveRequirement::class)->handle($actor, $set, null, requirementData($type, $rules));
    expect($requirement->type)->toBe($type)->and($requirement->rules)->toEqual($rules);
})->with([
    'field' => [RequirementType::Field, ['fields' => [['field' => 'legal_name', 'required' => true], ['field' => 'website', 'required' => false]]]],
    'question select' => [RequirementType::Question, ['kind' => 'select', 'options' => ['Yes, daily', 'Weekly']]],
    'training' => [RequirementType::Training, ['url' => 'https://example.com/video']],
    'document' => [RequirementType::Document, ['formats' => ['pdf', 'png'], 'max_mb' => 10]],
    'check' => [RequirementType::Check, ['check' => 'tin', 'fallback_formats' => ['pdf'], 'fallback_max_mb' => 5]],
    'bank account' => [RequirementType::BankAccount, []],
    'brand' => [RequirementType::Brand, ['needs_logo' => true]],
    'locations' => [RequirementType::Locations, ['min' => 3]],
    'agreement' => [RequirementType::Agreement, ['agreement_type' => 'partner']],
]);

it('refuses a bad key and a key already in the set', function () {
    $actor = requirementsManager();
    $set = app(SaveRequirementSet::class)->handle($actor, null, setData());
    app(SaveRequirement::class)->handle($actor, $set, null, requirementData());

    expect(fn () => app(SaveRequirement::class)->handle($actor, $set, null, requirementData(overrides: ['key' => 'Bad Key'])))->toThrow(ValidationException::class);
    expect(fn () => app(SaveRequirement::class)->handle($actor, $set, null, requirementData()))->toThrow(ValidationException::class);
});

it('does not change a key or a type once saved', function () {
    $actor = requirementsManager();
    $set = app(SaveRequirementSet::class)->handle($actor, null, setData());
    $requirement = app(SaveRequirement::class)->handle($actor, $set, null, requirementData());

    expect(fn () => app(SaveRequirement::class)->handle($actor, $set, $requirement, requirementData(overrides: ['key' => 'other'])))->toThrow(ValidationException::class);
    expect(fn () => app(SaveRequirement::class)->handle($actor, $set, $requirement, requirementData(RequirementType::Locations, ['min' => 1])))->toThrow(ValidationException::class);

    $edited = app(SaveRequirement::class)->handle($actor, $set, $requirement, requirementData(overrides: ['minutes' => 5, 'label' => ['en' => 'Pharmacist in charge']]));
    expect($edited->minutes)->toBe(5)->and($set->refresh()->version)->toBe(3);
});

it('retires a requirement and bumps the version', function () {
    $actor = requirementsManager();
    $set = app(SaveRequirementSet::class)->handle($actor, null, setData());
    $requirement = app(SaveRequirement::class)->handle($actor, $set, null, requirementData());

    app(RetireRequirement::class)->handle($actor, $requirement);

    expect($requirement->refresh()->retired_at)->not->toBeNull()
        ->and($set->refresh()->version)->toBe(3)
        ->and(RequirementSetRevision::query()->where('requirement_set_id', $set->id)->where('version', 3)->sole()->snapshot['requirements'])->toBe([]);

    // The key can be used again once retired.
    expect(app(SaveRequirement::class)->handle($actor, $set, null, requirementData())->id)->not->toBe($requirement->id);
});

it('refuses staff without the permission', function () {
    $actor = $this->staff(['core.admin.access', 'partners.partners.manage']);
    $set = RequirementSet::factory()->create();
    $requirement = Requirement::factory()->create(['requirement_set_id' => $set->id]);

    expect(fn () => app(SaveRequirementSet::class)->handle($actor, null, setData()))->toThrow(AuthorizationException::class);
    expect(fn () => app(SaveRequirement::class)->handle($actor, $set, null, requirementData()))->toThrow(AuthorizationException::class);
    expect(fn () => app(RetireRequirement::class)->handle($actor, $requirement))->toThrow(AuthorizationException::class);
});

it('writes audit entries with the version and changed columns only', function () {
    $actor = requirementsManager();
    $set = app(SaveRequirementSet::class)->handle($actor, null, setData());
    $requirement = app(SaveRequirement::class)->handle($actor, $set, null, requirementData(RequirementType::Training, ['url' => 'https://example.com/secret-video?pin=1234']));
    app(SaveRequirement::class)->handle($actor, $set, $requirement, requirementData(RequirementType::Training, ['url' => 'https://example.com/v2'], ['minutes' => 4]));
    app(RetireRequirement::class)->handle($actor, $requirement->refresh());

    $entries = AuditEntry::query()->whereIn('action', ['partners.requirement_set.saved', 'partners.requirement.saved', 'partners.requirement.retired'])->orderBy('id')->get();
    expect($entries->pluck('action')->all())->toBe(['partners.requirement_set.saved', 'partners.requirement.saved', 'partners.requirement.saved', 'partners.requirement.retired'])
        ->and($entries[2]->meta)->toMatchArray(['set' => $set->ulid, 'version' => 3, 'requirement' => 'pharmacist'])
        ->and($entries[2]->after['fields'])->toEqualCanonicalizing(['minutes', 'rules'])
        ->and(json_encode($entries->map(fn (AuditEntry $e): array => [$e->before, $e->after, $e->meta])))->not->toContain('example.com')
        ->not->toContain('1234')
        ->not->toContain('••••');
});
