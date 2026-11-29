<?php

declare(strict_types=1);

namespace Modules\Members\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The staff number form (prototype "Prove membership"). The staff number is
 * never flashed back: a page with an error shows the field empty.
 */
final class StaffNumberRequest extends FormRequest
{
    public const int FIRST_NAME_MAX = 60;

    public const int SURNAME_MAX = 80;

    public const int STAFF_NO_MAX = 40;

    /** @var list<string> */
    protected $dontFlash = ['staff_no', 'password', 'password_confirmation'];

    protected $redirectRoute = 'members.join.prove';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:'.self::FIRST_NAME_MAX],
            'surname' => ['required', 'string', 'max:'.self::SURNAME_MAX],
            'staff_no' => ['required', 'string', 'max:'.self::STAFF_NO_MAX, 'regex:/[\p{L}\p{N}]/u'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::nameMessages() + [
            'staff_no.*' => __('members.verify.errors.staff_no'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function nameMessages(): array
    {
        return [
            'first_name.max' => __('members.verify.errors.first_name_long', ['max' => self::FIRST_NAME_MAX]),
            'first_name.*' => __('members.verify.errors.first_name'),
            'surname.max' => __('members.verify.errors.surname_long', ['max' => self::SURNAME_MAX]),
            'surname.*' => __('members.verify.errors.surname'),
        ];
    }
}
