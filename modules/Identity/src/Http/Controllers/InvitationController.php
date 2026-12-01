<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Actions\AcceptInvitation;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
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

        // Staff sign in to the admin panel, union admins to the union portal, partner people to the partner portal.
        $panel = Filament::getPanel(match ($user->type) {
            UserType::Union => 'union',
            UserType::Partner => 'partner',
            default => 'admin',
        });

        return redirect()->to($panel?->getLoginUrl() ?? '/admin/login')->with('status', __('identity.invitation.accepted'));
    }
}
