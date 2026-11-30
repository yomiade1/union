<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Models\User;
use Modules\Members\Actions\AttachReferral;
use Modules\Members\Actions\EnsureReferralCode;
use Modules\Members\Enums\ReferralStatus;
use Modules\Members\Models\Member;
use Modules\Members\Models\Referral;
use Modules\Members\Support\MemberAccess;
use Modules\Members\Support\ReferralCookie;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Referrals (S3.19, MEM-07): the public invite link and the "Invite a co-worker"
 * screen (prototype SCREENS.invite). The link answers the same way for every
 * code, so codes cannot be tested from outside.
 */
final class ReferralController
{
    public const string HELP_KEY = 'members.invite';

    public function open(string $code): RedirectResponse
    {
        if (AttachReferral::enabled()) {
            $referrer = Member::query()->withoutGlobalScope(OrgScope::class)->where('referral_code', $code)->first();
            if ($referrer instanceof Member && $referrer->isConfirmed()) {
                ReferralCookie::queue($code);
            }
        }

        return redirect()->route('members.welcome');
    }

    public function invite(Request $request, EnsureReferralCode $codes): View
    {
        abort_unless(AttachReferral::enabled(), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $member = MemberAccess::member($user);
        abort_unless($member instanceof Member, 403);

        $code = $codes->handle($member);
        $link = url('/j/'.$code);
        $reward = AttachReferral::reward();

        $counts = Referral::query()->where('referrer_member_id', $member->id)
            ->where('status', '!=', ReferralStatus::Void)
            ->selectRaw('status, count(*) as n, coalesce(sum(reward_kobo), 0) as kobo')
            ->groupBy('status')->toBase()->get()->keyBy('status');
        $confirmed = $counts->get(ReferralStatus::Confirmed->value);

        return view('members::invite', [
            'link' => $link,
            'amount' => money($reward)->format(),
            'whatsapp' => 'https://wa.me/?text='.rawurlencode((string) __('members.invite.message', ['link' => $link])),
            'joined' => (int) $counts->sum('n'),
            'confirmed' => (int) ($confirmed->n ?? 0),
            'waiting' => money((int) ($confirmed->kobo ?? 0))->format(),
        ]);
    }
}
