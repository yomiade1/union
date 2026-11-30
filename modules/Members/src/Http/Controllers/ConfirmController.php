<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Modules\Identity\Actions\CheckSignInCode;
use Modules\Identity\Actions\RequestSignInCode;
use Modules\Identity\Codes\CodeChannel;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeRequestRefused;
use Modules\Identity\Http\Controllers\SignIn\PhoneController;
use Modules\Identity\Models\User;
use Modules\Identity\Support\SignInMessages;
use Modules\Members\Support\MemberReauth;

/**
 * "Check it's you" (S3.20, SECURITY §1): a text-message code for the member's own
 * phone, with the sign-in code actions and their limits. The right code marks
 * the session as checked (MemberReauth) and returns to `back`, a path on this
 * host only. Works without JavaScript.
 */
final class ConfirmController
{
    public const string HELP_KEY = 'members.confirm';

    /** Set once a code was sent from this page, so the code box shows. */
    public const string SENT_KEY = 'members.confirm.sent';

    public function show(Request $request): View
    {
        $user = self::user($request);

        return view('members::me.confirm', [
            'back' => MemberReauth::back($request->query('back')),
            'phone' => $user->phone_e164,
            'sent' => $request->session()->get(self::SENT_KEY) === $user->id,
            'length' => PhoneController::codeLength(),
        ]);
    }

    public function send(Request $request, RequestSignInCode $codes): RedirectResponse
    {
        $user = self::user($request);
        $back = MemberReauth::back($request->input('back'));
        $here = redirect('/app/me/confirm?back='.urlencode($back));
        $phone = $user->phone();
        if ($phone === null) {
            return $here->withErrors(['code' => __('members.confirm.no_phone')]);
        }

        try {
            $codes->handle($phone, (string) $request->ip(), CodeChannel::Sms, App::getLocale());
        } catch (CodeRequestRefused $refused) {
            return $here->withErrors(['code' => SignInMessages::refusal($refused)]);
        }
        $request->session()->put(self::SENT_KEY, $user->id);

        return $here->with('toast', __('members.confirm.sent'));
    }

    public function check(Request $request, CheckSignInCode $check): RedirectResponse
    {
        $user = self::user($request);
        $back = MemberReauth::back($request->input('back'));
        $here = redirect('/app/me/confirm?back='.urlencode($back));
        $phone = $user->phone();

        $request->validate(
            ['code' => ['required', 'string', 'regex:/^[0-9]+$/']],
            ['code.required' => __('identity.code.empty'), 'code.regex' => __('identity.code.numbers_only')],
        );
        if ($phone === null) {
            return $here->withErrors(['code' => __('members.confirm.no_phone')]);
        }

        try {
            $checked = $check->handle($phone, $request->string('code')->toString(), (string) $request->ip(), App::getLocale());
        } catch (CodeCheckFailed $failed) {
            return $here->withErrors(['code' => SignInMessages::failure($failed)]);
        }

        // The code was for the signed-in person's own phone; anything else should never happen, so end the session.
        if ($checked->id !== $user->id) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('members.welcome');
        }

        $request->session()->forget(self::SENT_KEY);
        MemberReauth::mark($request);

        return redirect($back);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
