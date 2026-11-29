<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\SignIn;

use App\Support\Phone\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;
use Modules\Identity\Actions\CheckSignInCode;
use Modules\Identity\Actions\RemoveAppPin;
use Modules\Identity\Actions\RequestSignInCode;
use Modules\Identity\Actions\SignInMember;
use Modules\Identity\Codes\CodeChannel;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeRequestRefused;
use Modules\Identity\Codes\WhatsAppCodeSender;
use Modules\Identity\Http\Controllers\UnlockController;
use Modules\Identity\Http\Middleware\RequireAppPin;
use Modules\Identity\Support\SignInMessages;

/**
 * Sign-in step 2: enter the code (prototype "Enter the code"), and ask for a
 * new one by text message or WhatsApp. Works without JavaScript; the
 * countdown is an extra.
 */
final class CodeController
{
    public const string HELP_KEY = 'identity.sign_in.code';

    public function show(Request $request, WhatsAppCodeSender $whatsApp): View|RedirectResponse
    {
        $phone = self::phone($request);
        if ($phone === null) {
            return redirect()->route('identity.sign_in');
        }

        $resendAt = $request->session()->get(PhoneController::SESSION_KEY.'.resend_at');

        return view('identity::sign-in.code', [
            'phone' => $phone,
            'length' => PhoneController::codeLength(),
            'resendAt' => is_int($resendAt) ? Carbon::createFromTimestamp($resendAt) : null,
            'whatsApp' => setting('identity.code.whatsapp_enabled') === true && $whatsApp->available(),
        ]);
    }

    public function store(Request $request, CheckSignInCode $check, SignInMember $signIn, RemoveAppPin $removePin): RedirectResponse
    {
        $phone = self::phone($request);
        if ($phone === null) {
            return redirect()->route('identity.sign_in');
        }

        $request->validate(
            ['code' => ['required', 'string', 'regex:/^[0-9]+$/']],
            ['code.required' => __('identity.code.empty'), 'code.regex' => __('identity.code.numbers_only')],
        );

        try {
            $member = $check->handle($phone, $request->string('code')->toString(), (string) $request->ip(), App::getLocale());
        } catch (CodeCheckFailed $failed) {
            return back()->withErrors(['code' => SignInMessages::failure($failed)]);
        }

        $signIn->handle($request, $member);
        $request->session()->forget(PhoneController::SESSION_KEY);

        // "Forgot your PIN?": the code is checked, so the old PIN can go (MEM-11).
        if ($request->session()->pull(UnlockController::RESET_KEY) === true && RequireAppPin::enabled()) {
            $removePin->handle($member, null, force: true);

            return redirect()->route('identity.pin.edit')->with('toast', __('identity.pin.set_new'));
        }

        return redirect()->intended('/app');
    }

    public function resend(Request $request, RequestSignInCode $requestCode): RedirectResponse
    {
        return $this->send($request, $requestCode, CodeChannel::Sms, 'identity.code.resent');
    }

    public function whatsapp(Request $request, RequestSignInCode $requestCode): RedirectResponse
    {
        return $this->send($request, $requestCode, CodeChannel::WhatsApp, 'identity.code.sent_whatsapp');
    }

    private function send(Request $request, RequestSignInCode $requestCode, CodeChannel $channel, string $toast): RedirectResponse
    {
        $phone = self::phone($request);
        if ($phone === null) {
            return redirect()->route('identity.sign_in');
        }

        try {
            $issued = $requestCode->handle($phone, (string) $request->ip(), $channel, App::getLocale());
        } catch (CodeRequestRefused $refused) {
            return redirect()->route('identity.sign_in.code')->withErrors(['code' => SignInMessages::refusal($refused)]);
        }

        PhoneController::remember($request, $phone, $issued);

        return redirect()->route('identity.sign_in.code')->with('toast', __($toast));
    }

    /** The number from step 1, or null when there is none. */
    private static function phone(Request $request): ?PhoneNumber
    {
        $e164 = $request->session()->get(PhoneController::SESSION_KEY.'.phone');

        return is_string($e164) ? PhoneNumber::tryParse($e164) : null;
    }
}
