<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers\Join;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Models\User;
use Modules\Members\Actions\RecordConsent;
use Modules\Members\Enums\ConsentPurpose;
use Modules\Members\Enums\ConsentSource;
use Modules\Members\Enums\VerificationResult;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\JoinSession;
use Modules\Members\Support\MemberAccess;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Prototype "Choose what we send you" (S3.10, MESSAGING §7, SECURITY §5): three
 * message choices, none ticked. Save records the ticked ones (source joining),
 * Skip records nothing; then the joining session is forgotten and the person
 * goes on by the result of their proof.
 */
final class ConsentController
{
    public const string HELP_KEY = 'members.join.consent';

    /** The verification the proof step just made (its id). */
    public const string SESSION_KEY = 'members.join.verification';

    /** The choices on this screen, in order (the field name is the purpose). */
    public const array PURPOSES = [ConsentPurpose::Deals, ConsentPurpose::UnionNews, ConsentPurpose::Programmes];

    public const string DONE = '/app/join/done';

    public const string PENDING = '/app/join/pending';

    public const string REJECTED = '/app/join/rejected';

    public function show(Request $request): View|RedirectResponse
    {
        $verification = $this->verification($request);
        if ($verification === null) {
            return redirect()->route('members.home');
        }

        $organisation = $verification->organisation;
        $union = $organisation?->union() ?? $organisation;

        return view('members::join.consent', [
            'purposes' => self::PURPOSES,
            'unionName' => $union?->name,
        ]);
    }

    public function store(Request $request, RecordConsent $record): RedirectResponse
    {
        $verification = $this->verification($request);
        $user = $request->user();
        if ($verification === null || ! $user instanceof User) {
            return redirect()->route('members.home');
        }

        if (! $request->has('skip')) {
            foreach (self::PURPOSES as $purpose) {
                if ($request->boolean($purpose->value)) {
                    $record->handle($user, $purpose, true, ConsentSource::Joining, $request->ip());
                }
            }
        }

        app(JoinSession::class)->forget($request);
        $request->session()->forget(self::SESSION_KEY);

        return redirect(match ($verification->result) {
            VerificationResult::Approved => self::DONE,
            VerificationResult::Review => self::PENDING,
            VerificationResult::Rejected => self::REJECTED,
            VerificationResult::Withdrawn => route('members.home'),
        });
    }

    /**
     * The verification in the session, while it belongs to the signed-in person.
     */
    private function verification(Request $request): ?MemberVerification
    {
        $id = $request->session()->get(self::SESSION_KEY);
        $user = $request->user();
        if (! is_int($id) || ! $user instanceof User) {
            return null;
        }

        $member = MemberAccess::member($user);
        if ($member === null) {
            return null;
        }

        return MemberVerification::query()->withoutGlobalScope(OrgScope::class)
            ->whereKey($id)->where('member_id', $member->id)->first();
    }
}
