<?php

declare(strict_types=1);

namespace Modules\Members\Http\Requests;

use App\Support\Phone\Rules\PhoneNumberRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Members\Data\FamilyInvite;
use Modules\Members\Enums\DependantRelation;

/**
 * The add form on the Family members screen (S3.18): a name, a Nigerian mobile number, who they are.
 */
final class FamilyRequest extends FormRequest
{
    protected $redirectRoute = 'members.family';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.FamilyInvite::NAME_MAX],
            'phone' => ['required', 'string', new PhoneNumberRule],
            'relation' => ['required', 'string', Rule::enum(DependantRelation::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.max' => __('members.family.errors.name_long'),
            'name.*' => __('members.family.errors.name'),
            'phone.required' => __('core.phone.invalid'),
            'relation.*' => __('members.family.errors.relation'),
        ];
    }
}
