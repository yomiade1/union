<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Modules\Offers\Data\OfferDraft;
use Modules\Offers\Enums\DiscountType;
use Modules\Offers\Enums\OfferType;
use Modules\Offers\Rules\Guardrails;
use Modules\Partners\Models\Partner;

uses(LazilyRefreshDatabase::class);

function draft(array $overrides = []): OfferDraft
{
    return new OfferDraft(...$overrides + [
        'type' => OfferType::InstoreRotating,
        'category' => 'food',
        'title' => ['en' => '15% off groceries'],
        'discountType' => DiscountType::Percent,
        'discountBps' => 1500,
    ]);
}

function guard(OfferDraft $draft): array
{
    $result = app(Guardrails::class)->check($draft, new Partner);

    return ['errors' => array_map(fn ($g) => $g->key, $result->errors), 'warnings' => array_map(fn ($g) => $g->key, $result->warnings), 'result' => $result];
}

it('passes a plain deal', function () {
    expect(guard(draft())['result']->passes())->toBeTrue()->and(guard(draft())['warnings'])->toBe([]);
});

it('finds each error', function (array $overrides, string $key) {
    expect(guard(draft($overrides))['errors'])->toContain($key);
})->with([
    'percent below the minimum' => [['discountBps' => 300], 'min_percent'],
    'amount below the minimum' => [['discountType' => DiscountType::Amount, 'discountBps' => null, 'discountKobo' => 10000], 'min_amount'],
    'static code above its cap' => [['type' => OfferType::InstoreStatic, 'discountBps' => 2000], 'static_max'],
    'static amount above its cap' => [['type' => OfferType::InstoreStatic, 'discountType' => DiscountType::Amount, 'discountBps' => null, 'discountKobo' => 60000], 'static_max'],
    'runs too long' => [['startsAt' => CarbonImmutable::parse('2027-01-11'), 'endsAt' => CarbonImmutable::parse('2028-03-01')], 'too_long'],
    'member price' => [['type' => OfferType::MemberPrice], 'member_price'],
    'empty title' => [['title' => ['en' => ' ']], 'title'],
    'title over 80' => [['title' => ['en' => str_repeat('a', 81)]], 'title'],
    'terms too long' => [['terms' => ['en' => str_repeat('a', 601)]], 'terms_long'],
    'medicine without exclusions' => [['category' => 'medicine'], 'exclusions'],
]);

it('finds each warning', function (array $overrides, string $key) {
    $found = guard(draft($overrides));

    expect($found['warnings'])->toContain($key)->and($found['result']->passes())->toBeTrue();
})->with([
    'capitals' => [['terms' => ['en' => 'ONE USE PER VISIT ONLY. NOT WITH OTHER OFFERS.']], 'capitals'],
    'terms apply' => [['title' => ['en' => '15% off, terms apply']], 'terms_apply'],
    'review words' => [['summary' => ['en' => 'Savings guaranteed every time']], 'review_words'],
    'over half off' => [['discountBps' => 6000], 'big_discount'],
]);

it('lets medicine pass with exclusions', function () {
    expect(guard(draft(['category' => 'medicine', 'exclusions' => ['en' => 'Prescription medicines']]))['errors'])->not->toContain('exclusions');
});

it('has an English message for each finding', function () {
    $result = guard(draft(['discountBps' => 300, 'category' => 'medicine', 'terms' => ['en' => 'NOT WITH OTHER OFFERS AT ALL']]))['result'];

    foreach ([...$result->errors, ...$result->warnings] as $finding) {
        expect($finding->message)->not->toStartWith('offers.guardrails.');
    }
    expect($result->errors[0]->message)->toBe('The discount must be at least 5%.');
});
