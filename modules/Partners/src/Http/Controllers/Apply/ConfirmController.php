<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers\Apply;

use App\Support\Phone\PhoneNumber;
use App\Support\Security\Mask;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use Modules\Identity\Actions\CheckEmailCode;
use Modules\Identity\Actions\CheckPhoneCode;
use Modules\Identity\Actions\RequestSignInCode;
use Modules\Identity\Actions\SendEmailCode;
use Modules\Identity\Codes\CodeChannel;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeFailure;
use Modules\Identity\Codes\CodeRefusal;
use Modules\Identity\Codes\CodeRequestRefused;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Identity\Support\SignInMessages;
use Modules\Partners\Actions\ConfirmContactPhone;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\ApplyStandIn;
use Modules\Partners\Support\PartnerAccess;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Check your email and phone" (S4.06, PTR-01): a partner account confirms its
 * email, and the contact phone of the partner it manages, each with a 6-digit
 * code. The first visit in a session sends whichever codes are missing, once
 * each. When both are confirmed the person goes to their partner's portal home.
 * Works without JavaScript. Guests go to the partner sign-in, except after an
 * application whose email already had an account (ApplyStandIn, M4 close
 * review): they see the same page, the phone code works as usual and an email
 * code is never right; nobody is signed in. Other kinds of account get 403.
 */
final class ConfirmController implements HasMiddleware
{
    public const string HELP_KEY = 'partners.apply.confirm';

    public const string SENT = 'partners.confirm.sent.';

    public static function middleware(): array
    {
        return [new Middleware(static function (Request $request, Closure $next): Response {
            $user = $request->user();
            if (! $user instanceof User) {
                return app(ApplyStandIn::class)->active() ? $next($request) : redirect()->guest(self::loginUrl());
            }
            abort_unless($user->type === UserType::Partner, 403);

            return $next($request);
        })];
    }

    public function show(Request $request, SendEmailCode $sendEmail, RequestSignInCode $sendPhone, ApplyStandIn $standIn): View|RedirectResponse
    {
        if ($request->user() === null) {
            return $this->standInPage($request, $sendPhone, $standIn);
        }
        $user = self::user($request);
        $partner = self::partnerToConfirm($user);

        if ($user->email_verified_at !== null && $partner === null) {
            return redirect()->to(self::homeUrl($user));
        }

        $sendErrors = [];
        if ($user->email_verified_at === null && ! $request->session()->has(self::SENT.'email')) {
            $request->session()->put(self::SENT.'email', true);
            try {
                $sendEmail->handle($user);
            } catch (CodeRequestRefused $refused) {
                $sendErrors['email_code'] = SignInMessages::refusal($refused);
            }
        }
        if ($partner !== null && ! $request->session()->has(self::SENT.'phone')) {
            $request->session()->put(self::SENT.'phone', true);
            try {
                $sendPhone->handle(PhoneNumber::fromE164($partner->contact_phone_e164), (string) $request->ip(), CodeChannel::Sms, app()->getLocale());
            } catch (CodeRequestRefused $refused) {
                $sendErrors['phone_code'] = SignInMessages::refusal($refused);
            }
        }

        $managed = self::managedPartner($user);

        return view('partners::apply.confirm', [
            'emailConfirmed' => $user->email_verified_at !== null,
            'maskedEmail' => Mask::email((string) $user->email),
            'phonePartner' => $managed,
            'phoneConfirmed' => $managed !== null && $partner === null,
            'maskedPhone' => $managed !== null ? PhoneNumber::fromE164($managed->contact_phone_e164)->masked() : null,
            'sendErrors' => $sendErrors,
            'length' => self::codeLength(),
        ]);
    }

    public function sendEmail(Request $request, SendEmailCode $sendEmail, ApplyStandIn $standIn): RedirectResponse
    {
        if ($request->user() === null) {
            $wait = $standIn->emailWait(self::setting('identity.code_resend_seconds'));

            return $wait > 0
                ? redirect()->route('partners.confirm')->withErrors(['email_code' => SignInMessages::refusal(new CodeRequestRefused(CodeRefusal::ResendTooSoon, $wait))])
                : redirect()->route('partners.confirm')->with('status', __('partners.confirm.sent_email'));
        }
        $user = self::user($request);
        if ($user->email_verified_at !== null) {
            return redirect()->route('partners.confirm');
        }

        try {
            $sendEmail->handle($user);
        } catch (CodeRequestRefused $refused) {
            return redirect()->route('partners.confirm')->withErrors(['email_code' => SignInMessages::refusal($refused)]);
        }

        return redirect()->route('partners.confirm')->with('status', __('partners.confirm.sent_email'));
    }

    public function checkEmail(Request $request, CheckEmailCode $check): RedirectResponse
    {
        if ($request->user() === null) {
            return redirect()->route('partners.confirm')->withErrors(['email_code' => (string) __(self::code($request) === ''
                ? 'identity.codes.failed.no_code_email' : 'identity.codes.failed.wrong_email')]);
        }
        $user = self::user($request);
        if ($user->email_verified_at === null) {
            try {
                $check->handle($user, self::code($request));
            } catch (CodeCheckFailed $failed) {
                return redirect()->route('partners.confirm')->withErrors(['email_code' => self::emailFailure($failed)]);
            }
        }

        return $this->next($user);
    }

    public function sendPhone(Request $request, RequestSignInCode $sendPhone, ApplyStandIn $standIn): RedirectResponse
    {
        if ($request->user() === null) {
            $phone = $standIn->phoneConfirmed() ? null : $standIn->phone();
        } else {
            $partner = self::partnerToConfirm(self::user($request));
            $phone = $partner === null ? null : PhoneNumber::fromE164($partner->contact_phone_e164);
        }
        if ($phone === null) {
            return redirect()->route('partners.confirm');
        }

        try {
            $sendPhone->handle($phone, (string) $request->ip(), CodeChannel::Sms, app()->getLocale());
        } catch (CodeRequestRefused $refused) {
            return redirect()->route('partners.confirm')->withErrors(['phone_code' => SignInMessages::refusal($refused)]);
        }

        return redirect()->route('partners.confirm')->with('status', __('partners.confirm.sent_phone'));
    }

    public function checkPhone(Request $request, ConfirmContactPhone $confirm, CheckPhoneCode $checkPhone, ApplyStandIn $standIn): RedirectResponse
    {
        if ($request->user() === null) {
            $phone = $standIn->phone();
            if ($phone !== null && ! $standIn->phoneConfirmed()) {
                try {
                    $checkPhone->handle($phone, self::code($request), (string) $request->ip());
                    $standIn->confirmPhone();
                } catch (CodeCheckFailed $failed) {
                    return redirect()->route('partners.confirm')->withErrors(['phone_code' => SignInMessages::failure($failed)]);
                }
            }

            return redirect()->route('partners.confirm');
        }
        $user = self::user($request);
        $partner = self::partnerToConfirm($user);
        if ($partner !== null) {
            try {
                $confirm->handle($user, $partner, self::code($request), (string) $request->ip());
            } catch (CodeCheckFailed $failed) {
                return redirect()->route('partners.confirm')->withErrors(['phone_code' => SignInMessages::failure($failed)]);
            }
        }

        return $this->next($user);
    }

    /**
     * The page for an application whose email already had an account: the same as a new applicant's, nothing behind it.
     */
    private function standInPage(Request $request, RequestSignInCode $sendPhone, ApplyStandIn $standIn): View
    {
        $sendErrors = [];
        $phone = $standIn->phone();
        if ($phone !== null && ! $standIn->phoneConfirmed() && ! $request->session()->has(self::SENT.'phone')) {
            $request->session()->put(self::SENT.'phone', true);
            try {
                $sendPhone->handle($phone, (string) $request->ip(), CodeChannel::Sms, app()->getLocale());
            } catch (CodeRequestRefused $refused) {
                $sendErrors['phone_code'] = SignInMessages::refusal($refused);
            }
        }

        return view('partners::apply.confirm', [
            'emailConfirmed' => false,
            'maskedEmail' => $standIn->maskedEmail(),
            'phonePartner' => $phone !== null ? true : null,
            'phoneConfirmed' => $standIn->phoneConfirmed(),
            'maskedPhone' => $phone?->masked(),
            'sendErrors' => $sendErrors,
            'length' => self::codeLength(),
        ]);
    }

    private static function setting(string $key): int
    {
        $value = setting($key);

        return is_int($value) ? $value : 0;
    }

    /** Back to the page while something is left, else the portal home. */
    private function next(User $user): RedirectResponse
    {
        if ($user->email_verified_at !== null && self::partnerToConfirm($user) === null) {
            return redirect()->to(self::homeUrl($user));
        }

        return redirect()->route('partners.confirm');
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * The first partner the person manages (partners.business.manage), whose contact phone shows here.
     */
    private static function managedPartner(User $user): ?Partner
    {
        return PartnerAccess::partnersFor($user)
            ->first(fn (Partner $partner): bool => PartnerAccess::allows($user, ConfirmContactPhone::BUSINESS_MANAGE, $partner));
    }

    /**
     * The first partner the person manages whose contact phone is not confirmed yet.
     */
    public static function partnerToConfirm(User $user): ?Partner
    {
        return PartnerAccess::partnersFor($user)->first(
            fn (Partner $partner): bool => $partner->contact_phone_confirmed_at === null
                && PartnerAccess::allows($user, ConfirmContactPhone::BUSINESS_MANAGE, $partner),
        );
    }

    private static function homeUrl(User $user): string
    {
        $partner = PartnerAccess::partnersFor($user)->first(fn (Partner $partner): bool => PartnerAccess::canEnter($user, $partner));

        return $partner instanceof Partner
            ? route('filament.partner.pages.home', ['tenant' => $partner])
            : (Filament::getPanel('partner')?->getUrl() ?? url('/partner'));
    }

    private static function loginUrl(): string
    {
        return Filament::getPanel('partner')?->getLoginUrl() ?? url('/partner/login');
    }

    private static function code(Request $request): string
    {
        return (string) preg_replace('/\D+/', '', $request->string('code')->toString());
    }

    private static function emailFailure(CodeCheckFailed $failed): string
    {
        return match ($failed->reason) {
            CodeFailure::NoCode => (string) __('identity.codes.failed.no_code_email'),
            CodeFailure::Wrong => (string) __('identity.codes.failed.wrong_email'),
            default => SignInMessages::failure($failed),
        };
    }

    private static function codeLength(): int
    {
        $length = setting('identity.code_length');

        return is_int($length) ? $length : 6;
    }
}
