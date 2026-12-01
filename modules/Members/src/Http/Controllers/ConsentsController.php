<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Models\User;
use Modules\Members\Actions\RecordConsent;
use Modules\Members\Enums\ConsentSource;
use Modules\Members\Http\Controllers\Join\ConsentController;
use Modules\Members\Models\Consent;
use Modules\Members\Support\MemberAccess;

/**
 * Message choices from Me (S3.20, SECURITY §5): the joining step's three boxes,
 * ticked as they stand now. Saving records each change, ticked or unticked
 * (source settings), so withdrawing is as easy as giving. M8's preferences
 * matrix replaces this page.
 */
final class ConsentsController
{
    public const string HELP_KEY = 'members.me.messages';

    public function show(Request $request): View
    {
        $user = self::user($request);
        $union = MemberAccess::member($user)?->union;

        $current = [];
        foreach (ConsentController::PURPOSES as $purpose) {
            $current[$purpose->value] = Consent::current($user, $purpose);
        }

        return view('members::me.messages', [
            'purposes' => ConsentController::PURPOSES,
            'current' => $current,
            'unionName' => $union?->name,
        ]);
    }

    public function store(Request $request, RecordConsent $record): RedirectResponse
    {
        $user = self::user($request);
        foreach (ConsentController::PURPOSES as $purpose) {
            $record->handle($user, $purpose, $request->boolean($purpose->value), ConsentSource::Settings, $request->ip());
        }

        return redirect()->route('members.consents')->with('toast', __('members.consents.saved'));
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
