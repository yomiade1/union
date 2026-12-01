<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers\Apply;

use App\Support\Phone\PhoneNumber;
use App\Support\Security\Honeypot;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;
use Modules\Core\Taxonomy\Terms;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Actions\SubmitPartnerApplication;
use Modules\Partners\Data\ApplicationData;
use Modules\Partners\Http\Requests\ApplicationRequest;
use Modules\Partners\Notifications\PartnerApplyEmailInUse;
use Modules\Partners\Support\ApplySession;
use Modules\Partners\Support\ApplyStandIn;
use Modules\Partners\Support\DuplicateFinder;
use Modules\Partners\Support\RestrictedCategories;

/**
 * The public partner application (S4.05, PTR-01): one short plain form that
 * works without JavaScript. Order on a post: validation, the Honeypot (a
 * failure shows the form again and stores nothing), a restricted category
 * (the not-eligible page, nothing stored), a likely existing partner (the
 * duplicate check, S4.07: the application waits in ApplySession), then the
 * account and draft partner; the person is signed in and sent to confirm their
 * email and phone.
 */
final class ApplicationController
{
    public const string HELP_KEY = 'partners.apply.form';

    public const string HELP_KEY_NOT_ELIGIBLE = 'partners.apply.not_eligible';

    public function create(Honeypot $honeypot, Terms $terms): View
    {
        return view('partners::apply.form', [
            'honeypot' => $honeypot->fields(),
            'types' => $terms->options('partner_type'),
            'categories' => $terms->options('partner_category'),
            'states' => NigerianStates::options(),
            'signInUrl' => Filament::getPanel('partner')?->getLoginUrl() ?? url('/partner/login'),
        ]);
    }

    public function store(ApplicationRequest $request, Honeypot $honeypot, Terms $terms, SubmitPartnerApplication $submit, DuplicateFinder $finder, ApplySession $session, ApplyStandIn $standIn): RedirectResponse
    {
        $valid = $request->validated();

        if (! $honeypot->passes($request)) {
            return redirect()->route('partners.apply');
        }

        $category = (string) $valid['category'];
        if (RestrictedCategories::refuses($category)) {
            return redirect()->route('partners.apply.not_eligible', ['category' => $category]);
        }

        // An email that already has an account: make nothing, tell the address, and show the applicant the same page
        // as a new one (M4 close review: the form must not say whose email it is).
        $holder = $request->emailHolder();
        if ($holder !== null) {
            $phone = PhoneNumber::parse((string) $valid['phone']);
            $session->forget();
            $standIn->start($request->email(), $phone);
            Notification::route('mail', $request->email())->notify(new PartnerApplyEmailInUse($holder === UserType::Partner));

            return redirect()->route('partners.confirm');
        }

        $data = new ApplicationData(
            businessName: trim((string) $valid['business_name']),
            type: $terms->findOrFail('partner_type', (string) $valid['type']),
            category: $terms->findOrFail('partner_category', $category),
            state: (string) $valid['state'],
            locations: (int) $valid['locations'],
            contactName: trim((string) $valid['contact_name']),
            phone: PhoneNumber::parse((string) $valid['phone']),
            email: $request->email(),
            passwordHash: Hash::make((string) $valid['password']),
            locale: app()->getLocale(),
            ip: (string) $request->ip(),
        );

        // A likely existing partner: ask before making another (S4.07).
        $matches = $finder->find($data);
        if ($matches->isNotEmpty()) {
            $session->put($data, $matches);

            return redirect()->route('partners.apply.duplicates');
        }

        [$user] = $submit->handle($data);

        return self::signIn($request, $user);
    }

    /**
     * Signs the new partner account in and sends it to confirm its email and phone.
     */
    public static function signIn(Request $request, User $user): RedirectResponse
    {
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->forget(ApplyStandIn::KEY);

        return redirect()->route('partners.confirm');
    }

    public function notEligible(Terms $terms): View
    {
        $slug = request()->string('category')->toString();
        $category = $slug === '' ? null : $terms->find('partner_category', $slug);
        abort_if($category === null, 404);

        $email = brand('support_email');

        return view('partners::apply.not-eligible', [
            'category' => $category->label(),
            'supportEmail' => is_string($email) && $email !== '' ? $email : null,
        ]);
    }
}
