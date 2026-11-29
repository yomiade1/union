<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;
use Modules\Core\Theme\ThemeCss;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;

/**
 * The member app's five tabs. Placeholders until M3 fills them (members, card,
 * deals, wallet).
 */
final class TabController
{
    public function home(Request $request): View
    {
        return view('members::tabs.home', ['name' => self::member($request)->name]);
    }

    public function deals(): View
    {
        return view('members::tabs.deals');
    }

    public function card(): View
    {
        return view('members::tabs.card');
    }

    public function wallet(): View
    {
        return view('members::tabs.wallet');
    }

    public function me(Request $request, ThemeCss $theme): View
    {
        $member = self::member($request);

        return view('members::tabs.me', [
            'devices' => Device::query()->where('user_id', $member->id)->whereNull('signed_out_at')->count(),
            'language' => (string) __('core.locales.'.App::getLocale()),
            'mode' => $theme->mode($request),
        ]);
    }

    private static function member(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
