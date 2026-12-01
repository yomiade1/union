<?php

declare(strict_types=1);

use Modules\Partners\Enums\RequirementGroup;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;

beforeEach(function () {
    // Start from no sets: the default sets from the data migration would match everyone.
    RequirementSet::query()->delete();
});

/**
 * @return list<string>
 */
function resolvedKeys(Modules\Partners\Models\Partner $partner): array
{
    return array_map(fn (ResolvedRequirement $r): string => $r->key, app(RequirementResolver::class)->for($partner));
}

it('matches everyone with an empty applies_to', function () {
    $this->requirementSet([['key' => 'owner']]);

    expect(resolvedKeys($this->partner()))->toBe(['owner'])
        ->and(resolvedKeys($this->partner(['type' => 'chain', 'category' => 'groceries', 'state' => 'KN', 'tier' => 'trusted'])))->toBe(['owner']);
});

it('filters by type, tier, category and state', function (array $appliesTo, array $matching, array $other) {
    $this->requirementSet([['key' => 'special']], $appliesTo);

    expect(resolvedKeys($this->partner($matching)))->toBe(['special'])
        ->and(resolvedKeys($this->partner($other)))->toBe([]);
})->with([
    'type' => [['types' => ['regulated']], ['type' => 'regulated'], ['type' => 'chain']],
    'tier' => [['tiers' => ['trusted', 'strategic']], ['tier' => 'strategic'], ['tier' => 'standard']],
    'category' => [['categories' => ['pharmacy']], ['category' => 'pharmacy'], ['category' => 'groceries']],
    'state' => [['states' => ['LA', 'OY']], ['state' => 'OY'], ['state' => 'KN']],
    'all lists at once' => [['types' => ['chain'], 'states' => ['LA']], ['type' => 'chain', 'state' => 'LA'], ['type' => 'chain', 'state' => 'KN']],
]);

it('merges two matching sets by key', function () {
    $this->requirementSet([['key' => 'owner'], ['key' => 'tax_number', 'sort' => 2]]);
    $this->requirementSet([['key' => 'owner'], ['key' => 'licence', 'group' => 'proof']], ['types' => ['local_business']]);

    expect(resolvedKeys($this->partner()))->toBe(['owner', 'tax_number', 'licence']);
});

it('takes rules and labels from the higher priority set', function () {
    $this->requirementSet([['key' => 'supply', 'label' => ['en' => 'Low'], 'rules' => ['kind' => 'text', 'max' => 100], 'minutes' => 2]], [], 100);
    $this->requirementSet([['key' => 'supply', 'label' => ['en' => 'High'], 'rules' => ['kind' => 'text', 'max' => 900], 'minutes' => 9]], [], 120);

    $resolved = app(RequirementResolver::class)->for($this->partner())[0];
    expect($resolved->label())->toBe('High')
        ->and($resolved->rules)->toEqual(['kind' => 'text', 'max' => 900])
        ->and($resolved->minutes)->toBe(9);
});

it('blocks if any set says so', function () {
    $this->requirementSet([['key' => 'supply', 'blocking' => false]], [], 120);
    $this->requirementSet([['key' => 'supply', 'blocking' => true]], [], 100);
    $this->requirementSet([['key' => 'extra', 'blocking' => false]], [], 100);

    $resolved = collect(app(RequirementResolver::class)->for($this->partner()))->keyBy('key');
    expect($resolved['supply']->blocking)->toBeTrue()
        ->and($resolved['extra']->blocking)->toBeFalse();
});

it('leaves out retired requirements', function () {
    $set = $this->requirementSet([['key' => 'owner'], ['key' => 'old']]);
    Requirement::query()->where('requirement_set_id', $set->id)->where('key', 'old')->update(['retired_at' => now()]);

    expect(resolvedKeys($this->partner()))->toBe(['owner']);
});

it('leaves out inactive sets', function () {
    $set = $this->requirementSet([['key' => 'owner']]);
    $set->forceFill(['active' => false])->save();

    expect(resolvedKeys($this->partner()))->toBe([]);
});

it('orders by group, then sort', function () {
    $this->requirementSet([
        ['key' => 'sign', 'group' => 'agreement', 'type' => 'agreement', 'rules' => ['agreement_type' => 'partner'], 'sort' => 0],
        ['key' => 'shops', 'group' => 'brand', 'type' => 'locations', 'rules' => ['min' => 1], 'sort' => 2],
        ['key' => 'logo', 'group' => 'brand', 'type' => 'brand', 'rules' => ['needs_logo' => true], 'sort' => 1],
        ['key' => 'cert', 'group' => 'proof', 'sort' => 0],
        ['key' => 'owner', 'group' => 'business', 'sort' => 5],
    ]);

    $resolved = app(RequirementResolver::class)->for($this->partner());
    expect(array_map(fn (ResolvedRequirement $r): string => $r->key, $resolved))->toBe(['owner', 'cert', 'logo', 'shops', 'sign'])
        ->and($resolved[0]->group)->toBe(RequirementGroup::Business)
        ->and($resolved[4]->type)->toBe(RequirementType::Agreement);
});

it('carries every field and the earliest created_at', function () {
    $this->requirementSet([['key' => 'licence', 'group' => 'proof', 'type' => 'document', 'rules' => ['formats' => ['pdf'], 'max_mb' => 5],
        'minutes' => 3, 'waivable' => true, 'expires' => true, 'help_key' => 'partners.help.licence', 'created_at' => now()->subDay()]], [], 120);
    $this->requirementSet([['key' => 'licence', 'created_at' => now()->subDays(3)]], [], 100);

    $r = app(RequirementResolver::class)->for($this->partner())[0];
    expect($r->type)->toBe(RequirementType::Document)
        ->and($r->minutes)->toBe(3)
        ->and($r->waivable)->toBeTrue()
        ->and($r->expires)->toBeTrue()
        ->and($r->autoPass)->toBeFalse()
        ->and($r->helpKey)->toBe('partners.help.licence')
        ->and($r->requirementId)->toBe(Requirement::query()->where('help_key', 'partners.help.licence')->value('id'))
        ->and($r->createdAt->isSameDay(now()->subDays(3)))->toBeTrue();
});

it('resolves in one query', function () {
    $this->requirementSet([['key' => 'owner'], ['key' => 'tax_number']]);
    $this->requirementSet([['key' => 'licence']], ['types' => ['local_business'], 'categories' => ['pharmacy']]);
    $partner = $this->partner();

    $this->assertQueryCountBelow(3, function () use ($partner) {
        expect(app(RequirementResolver::class)->for($partner))->toHaveCount(3);
    });
});
