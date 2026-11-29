<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Identity\Actions\SignOutMember;

/**
 * POST /sign-out: signs out on this device, then shows the welcome screen.
 */
final class SignOutController
{
    public function __invoke(Request $request, SignOutMember $signOut): RedirectResponse
    {
        $signOut->handle($request);

        // Prototype: Sign out → Welcome.
        return redirect()->to('/welcome');
    }
}
