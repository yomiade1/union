<?php

declare(strict_types=1);

use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Models\RequirementSet;
use Modules\Partners\Models\RequirementSetRevision;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;

it('has the three default sets and their requirements after migrate', function () {
    $sets = RequirementSet::query()->with('requirements')->orderBy('id')->get()->keyBy('name');

    expect($sets->keys()->all())->toBe(['Standard', 'Regulated businesses', 'Group buy suppliers'])
        ->and($sets['Standard']->applies_to)->toEqual(['types' => [], 'tiers' => [], 'categories' => [], 'states' => []])
        ->and($sets['Standard']->priority)->toBe(100)
        ->and($sets['Standard']->requirements->pluck('key')->all())->toBe(['business_details', 'owner', 'tax_number', 'cac', 'brand', 'locations', 'agreement', 'invite_staff', 'first_deal'])
        ->and($sets['Regulated businesses']->applies_to['types'])->toBe(['regulated'])
        ->and($sets['Regulated businesses']->priority)->toBe(110)
        ->and($sets['Regulated businesses']->requirements->pluck('key')->all())->toBe(['licence'])
        ->and($sets['Group buy suppliers']->applies_to['types'])->toBe(['group_buy_supplier'])
        ->and($sets['Group buy suppliers']->requirements->pluck('key')->all())->toBe(['bank_account', 'supply_capacity', 'first_deal'])
        // One revision per set from M4, one more each for the default review checklist (S5.02), one for invite_staff (S5.08),
        // and one each on Standard and Group buy suppliers for first_deal (S5.12).
        ->and(RequirementSetRevision::query()->count())->toBe(9);

    $standard = $sets['Standard']->requirements->keyBy('key');
    expect($standard['business_details']->rules)->toEqual(['fields' => [
        ['field' => 'legal_name', 'required' => true], ['field' => 'trading_name', 'required' => true], ['field' => 'website', 'required' => false],
    ]])
        ->and($standard['tax_number']->type)->toBe(RequirementType::Check)
        ->and($standard['tax_number']->auto_pass)->toBeTrue()
        ->and($standard['tax_number']->rules)->toEqual(['check' => 'tin', 'fallback_formats' => ['pdf', 'jpeg', 'png'], 'fallback_max_mb' => 5])
        ->and($standard['cac']->auto_pass)->toBeFalse()
        ->and($standard['cac']->group->value)->toBe('proof')
        ->and($standard['agreement']->minutes)->toBe(8)
        ->and($standard['locations']->rules)->toEqual(['min' => 1])
        ->and($standard['brand']->rules)->toEqual(['needs_logo' => true]);
    $licence = $sets['Regulated businesses']->requirements->first();
    expect($licence->expires)->toBeTrue()->and($licence->rules)->toEqual(['formats' => ['pdf', 'jpeg', 'png'], 'max_mb' => 10]);
    expect(Requirement::query()->where('label', '!=', '{}')->orWhere('why', '!=', '{}')->count())->toBe(0);
});

it('reads labels and reasons from the lang lines', function () {
    $resolved = collect(app(RequirementResolver::class)->for($this->partner()))->keyBy('key');

    expect($resolved['business_details']->label())->toBe('Business details')
        ->and($resolved['business_details']->why())->toBe('We filled these in from your CAC number. Check they are right.')
        ->and($resolved['tax_number']->label())->toBe('Tax number (TIN)')
        ->and($resolved['agreement']->why())->toBe('A short summary first, then the full terms. You type your name to sign.');
});

it('gives a regulated partner the Standard set plus the licence', function () {
    $keys = array_map(fn (ResolvedRequirement $r): string => $r->key, app(RequirementResolver::class)->for($this->partner(['type' => 'regulated'])));

    expect($keys)->toBe(['business_details', 'owner', 'tax_number', 'cac', 'licence', 'brand', 'locations', 'first_deal', 'invite_staff', 'agreement']);
});

it('gives a group buy supplier the bank account and supply capacity', function () {
    $resolved = collect(app(RequirementResolver::class)->for($this->partner(['type' => 'group_buy_supplier'])))->keyBy('key');

    expect($resolved->keys()->all())->toContain('bank_account', 'supply_capacity')
        ->not->toContain('licence')
        ->and($resolved['bank_account']->label())->toBe('Bank account')
        ->and($resolved['supply_capacity']->blocking)->toBeTrue()
        ->and($resolved['supply_capacity']->rules)->toEqual(['kind' => 'text', 'max' => 500]);
});
