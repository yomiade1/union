<?php

declare(strict_types=1);

namespace Modules\Partners\Requirements;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\RequirementType;

/**
 * The shape of `requirements.rules` for each type (S4.08, ADR-039). validate()
 * returns the rules with only the known keys, in a fixed order and with the
 * right types, or throws a ValidationException on `rules`. A key the type does
 * not know is refused.
 */
final class RequirementRules
{
    public const array FORMATS = ['pdf', 'jpeg', 'png', 'webp'];

    public const array QUESTION_KINDS = ['text', 'yes_no', 'select'];

    public const array AGREEMENT_TYPES = ['partner'];

    /**
     * @param  array<array-key, mixed>  $rules
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function validate(RequirementType $type, array $rules): array
    {
        [$allowed, $checks] = self::shape($type, $rules);

        $unknown = array_diff(array_map('strval', array_keys($rules)), $allowed);
        $validator = Validator::make($rules, $checks);
        if ($unknown !== [] || $validator->fails()) {
            throw ValidationException::withMessages(['rules' => __('partners.requirements.errors.rules', ['type' => $type->label()])]);
        }

        return self::normalise($type, $rules);
    }

    /**
     * The allowed keys and the checks for a type.
     *
     * @param  array<array-key, mixed>  $rules
     * @return array{0: list<string>, 1: array<string, mixed>}
     */
    private static function shape(RequirementType $type, array $rules): array
    {
        $formats = ['required', 'array', 'min:1', 'max:'.count(self::FORMATS)];
        $format = ['required', 'distinct', Rule::in(self::FORMATS)];
        $megabytes = ['required', 'integer', 'min:1', 'max:10'];

        return match ($type) {
            RequirementType::Field => [['fields'], [
                'fields' => ['required', 'array', 'list', 'min:1', 'max:6'],
                'fields.*' => ['required', 'array:field,required'],
                'fields.*.field' => ['required', 'distinct', Rule::enum(PartnerField::class)],
                'fields.*.required' => ['required', 'boolean:strict'],
            ]],
            RequirementType::Question => [['kind', 'options', 'max'], [
                'kind' => ['required', Rule::in(self::QUESTION_KINDS)],
                'options' => ($rules['kind'] ?? null) === 'select'
                    ? ['required', 'array', 'list', 'min:2', 'max:10']
                    : ['prohibited'],
                'options.*' => ['required', 'string', 'distinct', 'min:1', 'max:100'],
                'max' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            ]],
            RequirementType::Training => [['url'], [
                'url' => ['required', 'string', 'max:500', 'url:https'],
            ]],
            RequirementType::Document => [['formats', 'max_mb'], [
                'formats' => $formats,
                'formats.*' => $format,
                'max_mb' => $megabytes,
            ]],
            RequirementType::Check => [['check', 'fallback_formats', 'fallback_max_mb'], [
                'check' => ['required', Rule::enum(CheckType::class)],
                'fallback_formats' => $formats,
                'fallback_formats.*' => $format,
                'fallback_max_mb' => $megabytes,
            ]],
            RequirementType::BankAccount, RequirementType::Team => [[], []],
            RequirementType::Brand => [['needs_logo'], [
                'needs_logo' => ['required', 'boolean:strict'],
            ]],
            RequirementType::Locations, RequirementType::Offer => [['min'], [
                'min' => ['required', 'integer', 'min:1', 'max:1000'],
            ]],
            RequirementType::Agreement => [['agreement_type'], [
                'agreement_type' => ['required', Rule::in(self::AGREEMENT_TYPES)],
            ]],
        };
    }

    /**
     * @param  array<array-key, mixed>  $rules  already valid
     * @return array<string, mixed>
     */
    private static function normalise(RequirementType $type, array $rules): array
    {
        $list = fn (mixed $values): array => array_values(array_map('strval', is_array($values) ? $values : []));

        return match ($type) {
            RequirementType::Field => ['fields' => array_map(
                fn (array $field): array => ['field' => (string) $field['field'], 'required' => (bool) $field['required']],
                array_values(is_array($rules['fields']) ? $rules['fields'] : []),
            )],
            RequirementType::Question => array_filter([
                'kind' => (string) $rules['kind'],
                'options' => isset($rules['options']) ? $list($rules['options']) : null,
                'max' => isset($rules['max']) ? (int) $rules['max'] : null,
            ], fn (mixed $value): bool => $value !== null),
            RequirementType::Training => ['url' => (string) $rules['url']],
            RequirementType::Document => ['formats' => $list($rules['formats']), 'max_mb' => (int) $rules['max_mb']],
            RequirementType::Check => [
                'check' => (string) $rules['check'],
                'fallback_formats' => $list($rules['fallback_formats']),
                'fallback_max_mb' => (int) $rules['fallback_max_mb'],
            ],
            RequirementType::BankAccount, RequirementType::Team => [],
            RequirementType::Brand => ['needs_logo' => (bool) $rules['needs_logo']],
            RequirementType::Locations, RequirementType::Offer => ['min' => (int) $rules['min']],
            RequirementType::Agreement => ['agreement_type' => (string) $rules['agreement_type']],
        };
    }
}
