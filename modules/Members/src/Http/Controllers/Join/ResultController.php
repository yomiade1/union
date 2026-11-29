<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers\Join;

use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\NewDeviceNotice;
use Modules\Members\Data\CardView;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Enums\RejectReason;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\CardQr;
use Modules\Members\Support\MemberAccess;
use Modules\Members\Support\RejectionText;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Where a person stands after joining (S3.11): prototype "Your union is checking",
 * "Union could not confirm you" and "You're in". Each page shows only its own
 * standing; anyone else goes to /app and learns nothing about another state.
 */
final class ResultController
{
    public const string PENDING_HELP_KEY = 'members.join.pending';

    public const string REJECTED_HELP_KEY = 'members.join.rejected';

    public const string DONE_HELP_KEY = 'members.join.done';

    public function pending(Request $request): View|RedirectResponse
    {
        [$user, $member] = self::person($request);
        if ($member === null || MemberAccess::standing($user) !== MemberStanding::Pending) {
            return redirect()->route('members.home');
        }

        $open = self::latest($member, VerificationResult::Review);
        $union = (string) $member->union?->name;

        return view('members::join.pending', [
            'steps' => [
                ['state' => 'done', 'title' => __('members.pending.step_phone'), 'meta' => self::when($user->getAttribute('created_at'))],
                ['state' => 'done', 'title' => __('members.pending.step_sent'), 'meta' => self::when($open?->created_at)],
                ['state' => 'now', 'title' => __($open?->method === VerificationMethod::Payslip ? 'members.pending.step_photo' : 'members.pending.step_list', ['union' => $union]), 'meta' => __('members.pending.usually')],
                ['state' => 'todo', 'title' => __('members.pending.step_card')],
            ],
        ]);
    }

    public function rejected(Request $request): View|RedirectResponse
    {
        [$user, $member] = self::person($request);
        if ($member === null || MemberAccess::standing($user) !== MemberStanding::Rejected) {
            return redirect()->route('members.home');
        }

        $decision = self::latest($member, VerificationResult::Rejected);
        $reason = RejectReason::tryFrom((string) $decision?->reason) ?? RejectReason::NoMatch;

        return view('members::join.rejected', [
            'reason' => RejectionText::for($reason),
            'note' => $decision?->note,
            'payslipEnabled' => setting('members.verification.payslip_enabled', $member->organisation) === true,
        ]);
    }

    public function done(Request $request): View|RedirectResponse
    {
        [$user, $member] = self::person($request);
        if ($member === null || MemberAccess::standing($user) !== MemberStanding::Verified) {
            return redirect()->route('members.home');
        }

        $member->setRelation('user', $user);
        $card = CardView::for($member);

        return view('members::join.done', [
            'member' => $member,
            'card' => $card,
            'qr' => $card->cardNo === null ? null : CardQr::svg($card->cardNo),
            'firstName' => self::firstWord($user->name),
        ]);
    }

    private static function firstWord(?string $name): ?string
    {
        $first = preg_split('/\s+/u', trim((string) $name))[0] ?? '';

        return $first === '' ? null : $first;
    }

    /**
     * @return array{0: User, 1: ?Member}
     */
    private static function person(Request $request): array
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return [$user, MemberAccess::member($user)];
    }

    private static function latest(Member $member, VerificationResult $result): ?MemberVerification
    {
        return MemberVerification::query()->withoutGlobalScope(OrgScope::class)
            ->where('member_id', $member->id)->where('result', $result)
            ->latest('id')->first();
    }

    /**
     * "Today, 9:12am" or "10 Dec 2026, 4:30pm", in Lagos time.
     */
    private static function when(mixed $at): ?string
    {
        if (! $at instanceof CarbonInterface) {
            return null;
        }

        $local = $at->copy()->setTimezone(NewDeviceNotice::TIMEZONE)->locale(app()->getLocale());
        $time = $local->format('g:ia');

        return $local->isSameDay(now(NewDeviceNotice::TIMEZONE))
            ? __('members.when.today', ['time' => $time])
            : __('members.when.date', ['date' => $local->translatedFormat('j M Y'), 'time' => $time]);
    }
}
