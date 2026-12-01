<?php

declare(strict_types=1);

use App\Support\Settings\SettingDefinition;
use App\Support\Settings\SettingType;
use Illuminate\Support\Facades\Validator;

it('enforces the key format', function (string $key) {
    SettingDefinition::make($key);
})->with(['Core.locales', 'core', 'core.', 'core..locales', 'core.locales-list', 'core.2fa'])
    ->throws(InvalidArgumentException::class);

it('accepts a well-formed key', function () {
    expect(SettingDefinition::make('core.announcement.text')->key)->toBe('core.announcement.text');
});

it('enforces the module prefix', function () {
    SettingDefinition::make('groupbuys.refund_window_days')->assertPrefix(['core']);
})->throws(InvalidArgumentException::class, 'must start with');

it('allows an extra prefix when given', function () {
    SettingDefinition::make('brand.name')->assertPrefix(['core', 'brand']);
    SettingDefinition::make('core.locales')->assertPrefix(['core', 'brand']);
})->throwsNoExceptions();

it('refuses a setting that is both sensitive and public', function () {
    SettingDefinition::make('core.thing')->sensitive()->public();
})->throws(InvalidArgumentException::class, 'sensitive');

it('refuses public then sensitive too', function () {
    SettingDefinition::make('core.thing')->public()->sensitive();
})->throws(InvalidArgumentException::class, 'sensitive');

it('treats a secret as sensitive', function () {
    expect(SettingDefinition::make('core.thing')->type(SettingType::Secret)->sensitive)->toBeTrue();
});

it('rejects a bad value with each type\'s base rules', function (SettingType $type, mixed $bad, mixed $good) {
    $rules = ['value' => $type->baseRules()];

    expect(Validator::make(['value' => $bad], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['value' => $good], $rules)->passes())->toBeTrue();
})->with([
    'string' => [SettingType::String, ['x'], 'x'],
    'text' => [SettingType::Text, 123, 'Some words'],
    'rich text' => [SettingType::RichText, [], '<p>Hi</p>'],
    'integer' => [SettingType::Integer, 'abc', 5],
    'money' => [SettingType::Money, -1, 168000],
    'percent' => [SettingType::Percent, 10001, 1500],
    'boolean' => [SettingType::Boolean, 'maybe', true],
    'select' => [SettingType::Select, ['a'], 'a'],
    'multiselect' => [SettingType::MultiSelect, 'a', ['a', 'b']],
    'json' => [SettingType::Json, 'x', ['a' => 1]],
    'duration' => [SettingType::Duration, -5, 300],
    'time' => [SettingType::Time, '25:00', '09:30'],
    'date' => [SettingType::Date, '2026-13-01', '2026-12-01'],
    'colour' => [SettingType::Colour, 'red', '#1A2B3C'],
    'media' => [SettingType::Media, ['x'], 'brand/logo.png'],
    'url' => [SettingType::Url, 'http://example.com', 'https://example.com'],
    'email' => [SettingType::Email, 'nope', 'help@example.com'],
    'phone' => [SettingType::Phone, '0803 abc', '+2348034127756'],
    'list' => [SettingType::List, 'x', ['10.0.0.1']],
    'key value' => [SettingType::KeyValue, 'x', ['x' => 'https://example.com']],
    'secret' => [SettingType::Secret, ['x'], 's3cret-value'],
]);

it('casts raw values to the type', function () {
    expect(SettingType::Integer->cast('7'))->toBe(7)
        ->and(SettingType::Boolean->cast('1'))->toBeTrue()
        ->and(SettingType::Boolean->cast(0))->toBeFalse()
        ->and(SettingType::String->cast(null))->toBeNull()
        ->and(SettingType::List->cast(['a' => 'x']))->toBe(['x']);
});

it('adds the options rule for a select', function () {
    $definition = SettingDefinition::make('core.level')->type(SettingType::Select)->options(['info', 'danger'])->default('info');

    expect(Validator::make(['value' => 'info'], $definition->validationRules())->passes())->toBeTrue()
        ->and(Validator::make(['value' => 'other'], $definition->validationRules())->fails())->toBeTrue();
});

it('validates a whole-number list as integers', function () {
    $definition = SettingDefinition::make('core.days')->type(SettingType::List)->integerItems()
        ->itemRules(['min:1', 'max:120'])->rules(['max:5'])->default([30, 14, 3]);

    expect(Validator::make(['value' => [30, 14, 3]], $definition->validationRules())->passes())->toBeTrue()
        ->and(Validator::make(['value' => ['7']], $definition->validationRules())->passes())->toBeTrue()
        ->and(Validator::make(['value' => ['soon']], $definition->validationRules())->fails())->toBeTrue()
        ->and(Validator::make(['value' => [0]], $definition->validationRules())->fails())->toBeTrue()
        ->and(Validator::make(['value' => [121]], $definition->validationRules())->fails())->toBeTrue()
        ->and(Validator::make(['value' => [1, 2, 3, 4, 5, 6]], $definition->validationRules())->fails())->toBeTrue();
});
