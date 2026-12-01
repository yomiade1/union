<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Requests;

use App\Support\Phone\Rules\PhoneNumberRule;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Modules\Core\Taxonomy\Terms;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;

/**
 * The partner application form (S4.05, PTR-01). One email belongs to one kind
 * of account (ADR-037): an email any user already has, closed accounts too, is
 * refused, with a sign-in message when it is a partner account.
 */
final class ApplicationRequest extends FormRequest
{
    public const int NAME_MAX = 150;

    public const int CONTACT_MAX = 120;

    public const int LOCATIONS_MAX = 10000;

    public const int EMAIL_MAX = 254;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $terms = app(Terms::class);

        return [
            'business_name' => ['required', 'string', 'min:2', 'max:'.self::NAME_MAX],
            'type' => ['required', 'string', Rule::in(array_keys($terms->options('partner_type')))],
            'category' => ['required', 'string', Rule::in(array_keys($terms->options('partner_category')))],
            'state' => ['required', 'string', Rule::in(NigerianStates::CODES)],
            'locations' => ['required', 'integer', 'min:1', 'max:'.self::LOCATIONS_MAX],
            'contact_name' => ['required', 'string', 'min:2', 'max:'.self::CONTACT_MAX],
            'phone' => ['required', 'string', new PhoneNumberRule],
            'email' => ['required', 'string', 'email', 'max:'.self::EMAIL_MAX, $this->emailIsFree(...)],
            'password' => ['required', 'string', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $password = (string) __('partners.apply.errors.password');
        $mix = (string) __('partners.apply.errors.password_mix');

        return [
            'business_name.max' => (string) __('partners.apply.errors.business_name_long', ['max' => self::NAME_MAX]),
            'business_name.*' => (string) __('partners.apply.errors.business_name'),
            'type.*' => (string) __('partners.apply.errors.type'),
            'category.*' => (string) __('partners.apply.errors.category'),
            'state.*' => (string) __('partners.apply.errors.state'),
            'locations.*' => (string) __('partners.apply.errors.locations', ['max' => number_format(self::LOCATIONS_MAX)]),
            'contact_name.max' => (string) __('partners.apply.errors.contact_name_long', ['max' => self::CONTACT_MAX]),
            'contact_name.*' => (string) __('partners.apply.errors.contact_name'),
            'phone.required' => (string) __('partners.apply.errors.phone'),
            'email.required' => (string) __('partners.apply.errors.email'),
            'email.email' => (string) __('partners.apply.errors.email'),
            'email.max' => (string) __('partners.apply.errors.email'),
            'password.required' => $password,
            'password.min' => $password,
            'password.password.letters' => $mix,
            'password.password.numbers' => $mix,
            'password.password.uncompromised' => (string) __('partners.apply.errors.password_known'),
        ];
    }

    /**
     * The trimmed, lower-cased email.
     */
    public function email(): string
    {
        return mb_strtolower(trim($this->string('email')->toString()));
    }

    /**
     * @param  Closure(string): mixed  $fail
     */
    private function emailIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        $email = mb_strtolower(trim(is_string($value) ? $value : ''));
        $type = User::withTrashed()->whereRaw('lower(email) = ?', [$email])->value('type');

        if ($type === null) {
            return;
        }

        $fail((string) __(($type === UserType::Partner || $type === UserType::Partner->value)
            ? 'partners.apply.errors.email_taken'
            : 'partners.errors.other_account_type'));
    }
}
