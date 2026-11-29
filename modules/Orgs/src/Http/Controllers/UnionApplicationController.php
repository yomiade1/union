<?php

declare(strict_types=1);

namespace Modules\Orgs\Http\Controllers;

use App\Support\Phone\PhoneNumber;
use App\Support\Phone\Rules\PhoneNumberRule;
use App\Support\Security\Honeypot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Orgs\Actions\SubmitUnionApplication;
use Modules\Orgs\Data\UnionApplicationData;
use Modules\Orgs\Support\NigerianStates;

/**
 * The public union application form (ORG-02). A plain form post that works
 * without JavaScript; the POST is limited by `public-form` and checked by the
 * Honeypot after validation. A failed spam check shows the sent page and stores nothing.
 */
final class UnionApplicationController
{
    public const string HELP_KEY = 'orgs.apply.form';

    public const string HELP_KEY_SENT = 'orgs.apply.sent';

    public const int MESSAGE_MAX = 1000;

    public function create(Honeypot $honeypot): View
    {
        return view('orgs::apply.form', [
            'honeypot' => $honeypot->fields(),
            'states' => NigerianStates::options(),
            'days' => SubmitUnionApplication::replyDays(),
            'messageMax' => self::MESSAGE_MAX,
        ]);
    }

    public function store(Request $request, Honeypot $honeypot, SubmitUnionApplication $submit): RedirectResponse
    {
        $valid = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'short_name' => ['nullable', 'string', 'max:30'],
            'state' => ['required', 'string', Rule::in(array_keys(NigerianStates::options()))],
            'members_estimate' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_title' => ['nullable', 'string', 'max:80'],
            'contact_email' => ['required', 'string', 'email', 'max:254'],
            'contact_phone' => ['nullable', 'string', new PhoneNumberRule],
            'message' => ['nullable', 'string', 'max:'.self::MESSAGE_MAX],
            'can_act' => ['accepted'],
        ], [
            'name.required' => __('orgs.apply.errors.name'),
            'name.max' => __('orgs.apply.errors.name_long'),
            'short_name.max' => __('orgs.apply.errors.short_name_long'),
            'state.*' => __('orgs.apply.errors.state'),
            'members_estimate.*' => __('orgs.apply.errors.members_estimate'),
            'contact_name.required' => __('orgs.apply.errors.contact_name'),
            'contact_name.max' => __('orgs.apply.errors.contact_name_long'),
            'contact_title.max' => __('orgs.apply.errors.contact_title_long'),
            'contact_email.required' => __('orgs.apply.errors.contact_email'),
            'contact_email.*' => __('orgs.apply.errors.contact_email_format'),
            'message.max' => __('orgs.apply.errors.message_long', ['max' => self::MESSAGE_MAX]),
            'can_act.accepted' => __('orgs.apply.errors.can_act'),
        ]);

        // After validation, so a person who sends an incomplete form quickly still sees what to fix.
        if (! $honeypot->passes($request)) {
            return redirect()->route('orgs.apply.sent');
        }

        $phone = is_string($valid['contact_phone'] ?? null) && $valid['contact_phone'] !== ''
            ? PhoneNumber::parse($valid['contact_phone'])->e164()
            : null;

        $submit->handle(new UnionApplicationData(
            name: trim((string) $valid['name']),
            state: (string) $valid['state'],
            contactName: trim((string) $valid['contact_name']),
            contactEmail: (string) $valid['contact_email'],
            shortName: self::optional($valid['short_name'] ?? null),
            membersEstimate: isset($valid['members_estimate']) ? (int) $valid['members_estimate'] : null,
            contactTitle: self::optional($valid['contact_title'] ?? null),
            contactPhoneE164: $phone,
            message: self::optional($valid['message'] ?? null),
        ));

        return redirect()->route('orgs.apply.sent');
    }

    public function sent(): View
    {
        return view('orgs::apply.sent', ['days' => SubmitUnionApplication::replyDays()]);
    }

    private static function optional(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
