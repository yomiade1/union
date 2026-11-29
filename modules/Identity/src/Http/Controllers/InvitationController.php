<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Actions\AcceptInvitation;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;

final class InvitationController
{
    public function show(Request $request, User $user): View
    {
        abort_unless($user->status === UserStatus::Invited, 403, __('identity.invitation.used'));

        return view('identity::invitation.accept', [
            'user' => $user,
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, User $user, AcceptInvitation $accept): RedirectResponse
    {
        abort_unless($user->status === UserStatus::Invited, 403, __('identity.invitation.used'));

        $accept->handle($user, $request->string('password')->toString(), $request->string('password_confirmation')->toString());

        return redirect()->to('/admin/login')->with('status', __('identity.invitation.accepted'));
    }
}
