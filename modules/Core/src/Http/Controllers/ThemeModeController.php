<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Actions\SetThemeMode;
use Modules\Core\Support\SameHostBack;
use Modules\Core\Theme\ThemeCss;
use Modules\Identity\Models\User;

/**
 * POST /theme: Me → Appearance without JavaScript. Back to the page it came from, on this host.
 */
final class ThemeModeController
{
    public function __invoke(Request $request, SetThemeMode $setThemeMode): RedirectResponse
    {
        $request->validate(
            ['mode' => ['required', 'string', Rule::in(ThemeCss::MODES)]],
            ['mode.*' => __('core.theme_mode.invalid')],
        );

        $user = $request->user();
        $cookie = $setThemeMode->handle($user instanceof User ? $user : null, $request->string('mode')->toString());

        return redirect()->to(SameHostBack::url($request))->withCookie($cookie);
    }
}
