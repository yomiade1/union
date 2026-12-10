<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Modules\Identity\Models\User;
use Modules\Members\Contracts\DealsSurface;
use Modules\Members\Data\CardView;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Enums\VerificationMethod;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\CardQr;
use Modules\Members\Support\FirstName;
use Modules\Members\Support\MemberAccess;
use Modules\Orgs\Scopes\OrgScope;

/**
 * The Card tab (prototype "Card (centre tab)", MEM-04): a confirmed member's card
 * with its QR, or what to do next for every other standing; and the saved card page
 * that S3.15's service worker keeps for use without data.
 */
final class CardController
{
    /** Marks the screen for the help system. */
    public const string HELP_KEY = 'members.card';

    public function show(Request $request): View
    {
        $user = self::user($request);
        $standing = MemberAccess::standing($user);
        $member = MemberAccess::member($user);

        if ($standing === MemberStanding::Verified && $member instanceof Member) {
            return view('members::card.show', [...self::card($member, $user), 'empty' => null, 'rechecking' => self::rechecking($member),
                'codes' => app(DealsSurface::class)->cardCodes($user)]);
        }

        if ($standing === MemberStanding::Family) {
            // A family member never sees the member's card (S3.18, ADR-035): only the member's first name.
            $by = MemberAccess::familyOf($user)?->user;
            $first = $by === null ? null : FirstName::of($by);

            return view('members::card.show', ['card' => null, 'qr' => null, 'rechecking' => false, 'empty' => [
                'text' => $first === null ? (string) __('members.card.family_anon') : (string) __('members.card.family', ['name' => $first]),
                'link' => (string) __('members.card.family_deals'),
                'href' => route('members.deals'),
            ]]);
        }

        return view('members::card.show', ['card' => null, 'qr' => null, 'empty' => self::empty($standing), 'rechecking' => false]);
    }

    /**
     * Whether the member's union is checking them again (S3.16): the card still works meanwhile.
     */
    public static function rechecking(Member $member): bool
    {
        return MemberVerification::query()->withoutGlobalScope(OrgScope::class)
            ->where('member_id', $member->id)
            ->where('method', VerificationMethod::Recheck)
            ->where('result', VerificationResult::Review)
            ->exists();
    }

    public function offline(Request $request): Response
    {
        $user = self::user($request);
        $member = MemberAccess::member($user);
        abort_unless(MemberAccess::standing($user) === MemberStanding::Verified && $member instanceof Member, 404);

        $now = CarbonImmutable::now();
        $days = setting('members.card.offline_days');
        $days = is_int($days) && $days > 0 ? $days : 30;

        return response()->view('members::card.offline', [...self::card($member, $user), 'savedAt' => CardView::date($now),
            'codes' => app(DealsSurface::class)->offlineCardCodes($user)])
            ->header('X-Card-Cacheable', '1')
            ->header('X-Card-Expires', (string) $now->addDays($days)->getTimestamp());
    }

    /**
     * @return array{card: CardView, qr: ?\Illuminate\Support\HtmlString}
     */
    private static function card(Member $member, User $user): array
    {
        $member->setRelation('user', $user);
        $card = CardView::for($member);

        return ['card' => $card, 'qr' => $card->cardNo === null ? null : CardQr::svg($card->cardNo)];
    }

    /**
     * @return array{text: string, link: string, href: string}
     */
    private static function empty(MemberStanding $standing): array
    {
        [$text, $link, $route] = match ($standing) {
            MemberStanding::Pending => ['members.card.empty', 'members.card.see_progress', 'members.join.pending'],
            MemberStanding::Rejected => ['members.card.rejected', 'members.card.see_why', 'members.join.rejected'],
            MemberStanding::Lapsed => ['members.card.lapsed', 'members.card.confirm_again', 'members.join.prove'],
            default => ['members.card.empty', 'members.card.join', 'members.join.union'],
        };

        return ['text' => (string) __($text), 'link' => (string) __($link), 'href' => route($route)];
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
