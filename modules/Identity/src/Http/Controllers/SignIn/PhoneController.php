<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\SignIn;

use App\Support\Phone\PhoneNumber;
use App\Support\Phone\Rules\PhoneNumberRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;
use Modules\Identity\Actions\RequestSignInCode;
use Modules\Identity\Codes\CodeChannel;
use Modules\Identity\Codes\CodeRequestRefused;
use Modules\Identity\Codes\IssuedCode;
use Modules\Identity\Support\SignInMessages;

/**
 * Sign-in step 1: the phone number (prototype "Phone number"). A plain form
 * post; no JavaScript needed.
 */
final class PhoneController
{
    public const string HELP_KEY = 'identity.sign_in.phone';

    /** Session key: ['phone' => E.164, 'resend_at' => unix time]. */
    public const string SESSION_KEY = 'identity.sign_in';

    public function show(): View
    {
        return view('identity::sign-in.phone', [
            'prefix' => PhoneNumber::callingCode(),
            'length' => self::codeLength(),
        ]);
    }

    public function store(Request $request, RequestSignInCode $requestCode): RedirectResponse
    {
        $regions = setting('identity.code.allowed_regions');
        $request->validate(
            ['phone' => ['required', 'string', new PhoneNumberRule(regions: is_array($regions) ? array_values(array_filter($regions, is_string(...))) : [])]],
            ['phone.required' => __('identity.phone.empty')],
        );

        $phone = PhoneNumber::parse($request->string('phone')->toString());

        try {
            $issued = $requestCode->handle($phone, (string) $request->ip(), CodeChannel::Sms, App::getLocale());
        } catch (CodeRequestRefused $refused) {
            return back()->withInput($request->only('phone'))->withErrors(['phone' => SignInMessages::refusal($refused)]);
        }

        self::remember($request, $phone, $issued);

        return redirect()->route('identity.sign_in.code');
    }

    /** Keeps the number (encrypted session only) and when a new code may be sent. */
    public static function remember(Request $request, PhoneNumber $phone, IssuedCode $issued): void
    {
        $request->session()->put(self::SESSION_KEY, ['phone' => $phone->e164(), 'resend_at' => $issued->resendAt->getTimestamp()]);
    }

    public static function codeLength(): int
    {
        $length = setting('identity.code_length');

        return is_int($length) ? $length : 6;
    }
}
