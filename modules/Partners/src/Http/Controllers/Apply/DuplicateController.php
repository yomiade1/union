<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers\Apply;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Actions\FlagPartner;
use Modules\Partners\Actions\RequestPartnerAccess;
use Modules\Partners\Actions\SubmitPartnerApplication;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Models\Partner;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\ApplySession;
use Modules\Partners\Support\DuplicateFinder;

/**
 * The duplicate check (S4.07, PARTNERS §5 Stage 1). An application that looks
 * like an existing partner waits in ApplySession; the page offers those
 * partners by trading name and state only, and a partner matched by its
 * confirmed contact phone alone without any name (M4 close review: the page
 * must not tell a stranger which business holds a number). "Join your team's account" asks
 * the chosen partner's owners to add the person (no account is made, the
 * application is forgotten); "This is a different business" makes the partner
 * as S4.05, flagged for review.
 */
final class DuplicateController
{
    public const string HELP_KEY = 'partners.apply.duplicates';

    /** Session key: the trading name shown on the asked page, or true for a phone-only match (flashed). */
    public const string ASKED = 'partners.apply_asked';

    public function show(ApplySession $session): View|RedirectResponse
    {
        if ($session->data() === null) {
            return redirect()->route('partners.apply');
        }

        $partners = $this->offered($session);

        $named = $this->named($session);

        return view('partners::apply.duplicates', [
            'partners' => $partners,
            'named' => $named,
            'states' => $partners->mapWithKeys(fn (Partner $partner): array => [$partner->ulid => NigerianStates::name($partner->state)])->all(),
        ]);
    }

    public function join(Request $request, ApplySession $session, RequestPartnerAccess $requestAccess): RedirectResponse
    {
        $data = $session->data();
        if ($data === null) {
            return redirect()->route('partners.apply');
        }

        $valid = $request->validate(
            ['partner' => ['required', 'string', Rule::in($session->offered())]],
            ['partner.required' => __('partners.duplicates.errors.partner'), 'partner.in' => __('partners.duplicates.errors.partner')],
        );

        $partner = $this->offered($session)->firstWhere('ulid', (string) $valid['partner']);
        if (! $partner instanceof Partner) {
            return redirect()->route('partners.apply.duplicates')->withErrors(['partner' => __('partners.duplicates.errors.partner')]);
        }

        $requestAccess->handle($partner, $data->contactName, $data->email);
        $named = $this->named($session);
        $session->forget();

        // A phone-only match is never named, here either.
        return redirect()->route('partners.apply.asked')
            ->with(self::ASKED, ($named[$partner->ulid] ?? false) ? $partner->trading_name : true);
    }

    public function different(Request $request, ApplySession $session, SubmitPartnerApplication $submit, FlagPartner $flag): RedirectResponse
    {
        $data = $session->data();
        if ($data === null) {
            return redirect()->route('partners.apply');
        }

        $matches = collect($session->matches());
        [$user, $partner] = $submit->handle($data);

        foreach ([DuplicateFinder::PHONE => PartnerFlag::DuplicatePhone, DuplicateFinder::NAME => PartnerFlag::DuplicateName] as $signal => $partnerFlag) {
            $matched = $matches->where('signal', $signal);
            if ($matched->isEmpty()) {
                continue;
            }
            $detail = ['partners' => $matched->pluck('partner')->values()->all()];
            if ($signal === DuplicateFinder::NAME) {
                $detail['score'] = (float) $matched->max('score');
            }
            $flag->handle($partner, $partnerFlag, $detail);
        }

        $session->forget();

        return ApplicationController::signIn($request, $user);
    }

    public function asked(Request $request): View|RedirectResponse
    {
        $name = $request->session()->get(self::ASKED);
        if ($name !== true && (! is_string($name) || $name === '')) {
            return redirect()->route('partners.apply');
        }

        return view('partners::apply.asked', ['name' => $name === true ? null : $name]);
    }

    /**
     * Whether each offered partner may be shown by name (ulid => bool).
     *
     * @return array<string, bool>
     */
    private function named(ApplySession $session): array
    {
        return array_column($session->matches(), 'named', 'partner');
    }

    /**
     * The partners offered, in the order found, still open.
     *
     * @return Collection<int, Partner>
     */
    private function offered(ApplySession $session): Collection
    {
        $ulids = $session->offered();
        $partners = Partner::query()->withoutGlobalScope(PartnerScope::class)
            ->whereIn('ulid', $ulids)
            ->get(['id', 'ulid', 'trading_name', 'state'])
            ->keyBy('ulid');

        return collect($ulids)->map(fn (string $ulid): ?Partner => $partners->get($ulid))->filter()->values();
    }
}
