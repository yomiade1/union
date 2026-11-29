<?php

declare(strict_types=1);

namespace App\Support\Settings;

use App\Support\Phone\PhoneNumber;
use App\Support\Phone\Rules\PhoneNumberRule;

/**
 * The value types a setting can have (docs/CONFIGURATION.md §2). Each type has
 * base validation rules and casts a stored or submitted value to its PHP form.
 */
enum SettingType: string
{
    private const string E164 = '/^\+[1-9][0-9]{7,14}$/';

    case String = 'string';
    case Text = 'text';
    case RichText = 'rich_text';
    case Integer = 'integer';
    case Money = 'money';
    case Percent = 'percent';
    case Boolean = 'boolean';
    case Select = 'select';
    case MultiSelect = 'multiselect';
    case Json = 'json';
    case Duration = 'duration';
    case Time = 'time';
    case Date = 'date';
    case Colour = 'colour';
    case Media = 'media';
    case Url = 'url';
    case Email = 'email';
    case Phone = 'phone';
    case List = 'list';
    case KeyValue = 'key_value';
    case Secret = 'secret';

    /**
     * Rules every value of this type must pass, before the definition's own rules.
     *
     * @return list<mixed>
     */
    public function baseRules(): array
    {
        return match ($this) {
            self::String, self::Secret => ['string', 'max:255'],
            self::Text => ['string', 'max:5000'],
            self::RichText => ['string', 'max:50000'],
            self::Integer => ['integer'],
            // Money is integer kobo, percent is basis points (10000 = 100%), duration is seconds.
            self::Money, self::Duration => ['integer', 'min:0'],
            self::Percent => ['integer', 'between:0,10000'],
            self::Boolean => ['boolean'],
            self::Select => ['string'],
            self::MultiSelect, self::List => ['array', 'list'],
            self::Json, self::KeyValue => ['array'],
            self::Time => ['date_format:H:i'],
            self::Date => ['date_format:Y-m-d'],
            self::Colour => ['regex:/^#[0-9A-Fa-f]{6}$/'],
            self::Media => ['string', 'max:2048'],
            self::Url => ['url:https', 'max:2048'],
            self::Email => ['email', 'max:255'],
            // Any valid number, in any form people type it (0803 412 7756); cast() stores E.164.
            self::Phone => ['string', new PhoneNumberRule(regions: [], mobileOnly: false)],
        };
    }

    /**
     * Rules for each item of a list or map value, if the type has any.
     *
     * @return list<string>
     */
    public function itemRules(): array
    {
        return match ($this) {
            self::MultiSelect, self::List, self::KeyValue => ['string', 'max:2048'],
            default => [],
        };
    }

    public function isScalar(): bool
    {
        return ! in_array($this, [self::MultiSelect, self::List, self::Json, self::KeyValue], true);
    }

    public function cast(mixed $raw): mixed
    {
        if ($raw === null) {
            return null;
        }

        return match ($this) {
            self::Integer, self::Money, self::Percent, self::Duration => is_numeric($raw) ? (int) $raw : $raw,
            self::Boolean => filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $raw,
            self::MultiSelect, self::List => is_array($raw) ? array_values($raw) : $raw,
            self::Json, self::KeyValue => $raw,
            // Stored values are already E.164 and are not parsed again on every read.
            self::Phone => is_string($raw) && preg_match(self::E164, $raw) !== 1 ? (PhoneNumber::tryParse($raw)?->e164() ?? $raw) : $raw,
            default => is_scalar($raw) ? (string) $raw : $raw,
        };
    }
}
