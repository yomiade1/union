<?php

declare(strict_types=1);

namespace Modules\Members\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Members\Support\PayslipImage;

/**
 * The payslip form: names, the photo and the consent box. The photo itself is
 * checked by PayslipImage (type sniffed from the contents, sides, pixels).
 */
final class PayslipRequest extends FormRequest
{
    protected $redirectRoute = 'members.join.payslip';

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
            'first_name' => ['required', 'string', 'max:'.StaffNumberRequest::FIRST_NAME_MAX],
            'surname' => ['required', 'string', 'max:'.StaffNumberRequest::SURNAME_MAX],
            'payslip' => ['required', 'file'],
            'consent' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return StaffNumberRequest::nameMessages() + [
            'payslip.uploaded' => __('members.verify.payslip_refused.too_large', ['mb' => PayslipImage::maxMb()]),
            'payslip.*' => __('members.verify.errors.payslip'),
            'consent.*' => __('members.verify.errors.consent'),
        ];
    }
}
