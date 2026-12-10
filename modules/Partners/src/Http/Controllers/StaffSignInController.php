<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers;

use App\Support\Phone\PhoneNumber;
use App\Support\Phone\Rules\PhoneNumberRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Http\Controllers\SignIn\PhoneController;
use Modules\Identity\Support\SignInMessages;
use Modules\Partners\Actions\RequestStaffCode;
use Modules\Partners\Actions\SignInStaffByCode;
use Modules\Partners\Support\PhoneSignIn;

/**
 * Cashier sign-in with a phone and a text code (S5.09, ADR-048):
 * /partner/sign-in/phone, then /partner/sign-in/phone/code. Plain forms, no
 * JavaScript needed. The first step always answers the same, whether or not
 * the phone belongs to a cashier. The number is kept only in the session.
 */
final class StaffSignInController
{
    public const string HELP_KEY = 'partners.staff_sign_in';

    /** Session key: the E.164 number typed in step 1. */
    public const string SESSION_KEY = 'partners.staff_sign_in';

    public function phone(): View
    {
        abort_unless(PhoneSignIn::enabled(), 404);

        return view('partners::staff-sign-in.phone', ['prefix' => PhoneNumber::callingCode()]);
    }

    public function sendCode(Request $request, RequestStaffCode $send): RedirectResponse
    {
        abort_unless(PhoneSignIn::enabled(), 404);
        $request->validate(
            ['phone' => ['required', 'string', new PhoneNumberRule(regions: ['NG'])]],
            ['phone.required' => __('identity.phone.empty')],
        );
        $phone = PhoneNumber::parse($request->string('phone')->toString());
        $send->handle($phone, (string) $request->ip());
        $request->session()->put(self::SESSION_KEY, $phone->e164());

        return redirect()->route('partners.staff_sign_in.code')->with('status', __('partners.staff_sign_in.sent'));
    }

    public function code(Request $request): View|RedirectResponse
    {
        abort_unless(PhoneSignIn::enabled(), 404);
        $phone = self::phoneOf($request);
        if ($phone === null) {
            return redirect()->route('partners.staff_sign_in');
        }

        return view('partners::staff-sign-in.code', ['phone' => $phone, 'length' => PhoneController::codeLength()]);
    }

    public function signIn(Request $request, SignInStaffByCode $signIn): RedirectResponse
    {
        abort_unless(PhoneSignIn::enabled(), 404);
        $phone = self::phoneOf($request);
        if ($phone === null) {
            return redirect()->route('partners.staff_sign_in');
        }
        $request->validate(
            ['code' => ['required', 'string', 'regex:/^[0-9]+$/']],
            ['code.required' => __('identity.code.empty'), 'code.regex' => __('identity.code.numbers_only')],
        );

        try {
            $signIn->handle($phone, $request->string('code')->toString(), $request);
        } catch (CodeCheckFailed $failed) {
            return back()->withErrors(['code' => SignInMessages::failure($failed)]);
        }
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('filament.partner.tenant');
    }

    private static function phoneOf(Request $request): ?PhoneNumber
    {
        $e164 = $request->session()->get(self::SESSION_KEY);

        return is_string($e164) ? PhoneNumber::tryParse($e164) : null;
    }
}
