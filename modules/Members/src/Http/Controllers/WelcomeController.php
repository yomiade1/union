<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers;

use Illuminate\Support\Facades\App;
use Illuminate\View\View;
use Modules\Core\Http\Middleware\SetLocale;

/**
 * GET /welcome: what the app is for, and the language choice (PLT-03). The
 * language form is a plain GET to /locale, sent on change by autoSubmit.
 */
final class WelcomeController
{
    public const string HELP_KEY = 'members.welcome';

    public function __invoke(): View
    {
        $languages = [];
        foreach (SetLocale::allowed() as $code) {
            $languages[$code] = (string) __('core.locales.'.$code);
        }

        return view('members::welcome', [
            'languages' => $languages,
            'current' => App::getLocale(),
        ]);
    }
}
