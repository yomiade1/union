<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Theme\ThemeCss;
use Modules\Identity\Models\User;
use Modules\Members\Contracts\DealsSurface;
use Modules\Members\Data\CardView;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Models\Member;
use Modules\Members\Savings\SavingsMonth;
use Modules\Members\Savings\SavingsSource;
use Modules\Members\Support\FirstName;
use Modules\Members\Support\MemberAccess;
use Modules\Members\Support\MeMenu;
use Symfony\Component\HttpFoundation\Response;

/**
 * The member app's tabs: Home with the savings record and Me (S3.17); Deals
 * comes from DealsSurface (S5.10) and Wallet stays a placeholder until M6. The Card tab is CardController (S3.14).
 */
final class TabController
{
    public function home(Request $request, SavingsSource $savings): View
    {
        $user = self::user($request);
        $member = MemberAccess::member($user);
        $standing = MemberAccess::standing($user);
        $summary = $savings->summary($user);

        return view('members::tabs.home', [
            'first' => FirstName::of($user),
            'place' => self::place($member, $user),
            'standing' => $standing,
            'rechecking' => $standing === MemberStanding::Verified && $member instanceof Member && CardController::rechecking($member),
            'summary' => $summary,
            'bars' => array_map(fn (SavingsMonth $month): array => [
                'label' => $month->label,
                'value' => $month->saved->kobo,
                'display' => $month->saved->format(),
            ], $summary->months),
            // The wallet arrives in M6.
            'wallet' => money(0),
            // Deals on Home (DealsSurface, S5.10).
            'deals' => app(DealsSurface::class)->homeSection($user),
        ]);
    }

    public function deals(Request $request, DealsSurface $deals): Response
    {
        return $deals->tab($request);
    }

    public function wallet(): View
    {
        return view('members::tabs.wallet');
    }

    public function me(Request $request, ThemeCss $theme): View
    {
        $user = self::user($request);
        $member = MemberAccess::member($user);

        return view('members::tabs.me', [
            'name' => self::filled($user->name),
            'place' => self::place($member, $user),
            'badge' => self::badge(MemberAccess::standing($user), $member),
            'menu' => MeMenu::for($user),
            'mode' => $theme->mode($request),
        ]);
    }

    /**
     * @return array{text: string, variant: string}|null
     */
    private static function badge(MemberStanding $standing, ?Member $member): ?array
    {
        $key = match ($standing) {
            MemberStanding::Verified => $member?->status === MemberStatus::Retired ? 'retired' : 'verified',
            MemberStanding::Pending => 'pending',
            MemberStanding::Rejected => 'rejected',
            MemberStanding::Lapsed => 'lapsed',
            MemberStanding::Family => 'family',
            default => null,
        };
        if ($key === null) {
            return null;
        }

        $variant = match ($key) {
            'verified', 'retired' => 'success',
            'pending', 'family' => 'info',
            default => 'warning',
        };

        return ['text' => (string) __('members.status.badge.'.$key), 'variant' => $variant];
    }

    private static function place(?Member $member, User $user): ?string
    {
        if ($member === null) {
            return null;
        }
        $member->setRelation('user', $user);

        return CardView::for($member)->place();
    }

    private static function filled(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
