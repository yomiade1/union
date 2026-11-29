<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Core\Theme\Tokens;
use Modules\Identity\Models\User;

/**
 * Every UI component in every state, the type specimen, the contrast table and a
 * theme preview, for checking screens against the reference prototype.
 */
final class ComponentGalleryController
{
    public const string HELP_KEY = 'core.admin.ui';

    public function __invoke(Request $request, Tokens $tokens): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return redirect()->guest(Filament::getPanel('admin')?->getLoginUrl() ?? url('/admin/login'));
        }
        abort_unless($user->can('core.ui.view'), 403, __('core.errors.not_allowed'));

        return view('core::gallery.index', [
            'light' => Tokens::checks($tokens->light()),
            'dark' => Tokens::checks($tokens->dark()),
            'swatches' => $tokens->light(),
        ]);
    }
}
