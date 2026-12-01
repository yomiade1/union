<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers\Join;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Identity\Models\User;
use Modules\Members\Actions\AttachReferral;
use Modules\Members\Actions\SubmitPayslip;
use Modules\Members\Actions\SubmitStaffNumber;
use Modules\Members\Data\PayslipProof;
use Modules\Members\Data\StaffNumberProof;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Exceptions\PayslipRefused;
use Modules\Members\Exceptions\ProofRefused;
use Modules\Members\Http\Requests\PayslipRequest;
use Modules\Members\Http\Requests\StaffNumberRequest;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\JoinSession;
use Modules\Members\Support\MemberAccess;
use Modules\Members\Support\PayslipImage;
use Modules\Members\Support\ProofMessages;
use Modules\Members\Support\ReferralCookie;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Scopes\OrgScope;
use Modules\Orgs\Support\UnionSearch;

/**
 * Prototype "Prove membership" (S3.10): the staff number form and the payslip
 * photo form, as two pages linked like a segmented control. Plain form posts
 * (the payslip one multipart), so both work without JavaScript. Needs the union
 * (and branch) chosen in JoinSession; a confirmed member goes to /app.
 */
final class ProveController
{
    public const string HELP_KEY = 'members.join.prove';

    public const string PAYSLIP_HELP_KEY = 'members.join.payslip';

    /** Error bag key for a refusal that belongs to no single field (the summary links to the form). */
    public const string FORM_ERROR = 'proof';

    public function __construct(
        private readonly JoinSession $join,
        private readonly UnionSearch $unions,
        private readonly AttachReferral $referrals,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        return $this->page($request, payslip: false);
    }

    public function showPayslip(Request $request): View|RedirectResponse
    {
        return $this->page($request, payslip: true);
    }

    public function store(StaffNumberRequest $request, SubmitStaffNumber $submit): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof RedirectResponse) {
            return $context;
        }
        [$user, $union, $branch] = $context;

        try {
            $verification = $submit->handle($user, new StaffNumberProof(
                $union,
                $branch,
                $request->string('staff_no')->toString(),
                $request->string('first_name')->toString(),
                $request->string('surname')->toString(),
            ));
        } catch (ProofRefused $refused) {
            return $this->refused($request, $refused, 'members.join.prove');
        } catch (InvalidArgumentException) {
            return redirect()->route('members.join.union');
        }

        return $this->next($request, $verification);
    }

    public function storePayslip(PayslipRequest $request, SubmitPayslip $submit): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof RedirectResponse) {
            return $context;
        }
        [$user, $union, $branch] = $context;

        $file = $request->file('payslip');
        abort_unless($file instanceof UploadedFile, 422);

        try {
            $verification = $submit->handle($user, new PayslipProof(
                $union,
                $branch,
                $request->string('first_name')->toString(),
                $request->string('surname')->toString(),
                $file,
                $request->boolean('consent'),
                $request->ip(),
            ));
        } catch (PayslipRefused $refused) {
            return redirect()->route('members.join.payslip')
                ->withErrors(['payslip' => ProofMessages::payslip($refused)])
                ->withInput($request->only('first_name', 'surname', 'consent'));
        } catch (ProofRefused $refused) {
            return $this->refused($request, $refused, 'members.join.payslip');
        } catch (InvalidArgumentException) {
            return redirect()->route('members.join.union');
        }

        return $this->next($request, $verification);
    }

    private function page(Request $request, bool $payslip): View|RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof RedirectResponse) {
            return $context;
        }
        [$user, $union, $branch] = $context;

        $payslipEnabled = self::payslipEnabled($branch ?? $union);
        if ($payslip && ! $payslipEnabled) {
            return redirect()->route('members.join.prove');
        }

        $member = MemberAccess::member($user);
        $meta = $member instanceof Member ? $member->meta : [];
        $firstName = is_string($meta['first_name'] ?? null) ? $meta['first_name'] : null;

        return view($payslip ? 'members::join.payslip' : 'members::join.prove', [
            'union' => $union,
            'payslipEnabled' => $payslipEnabled,
            'firstName' => $firstName,
            'surname' => $member?->surname,
            'tryAgain' => $member instanceof Member && $member->staff_no_hash !== null,
            'keepDays' => self::keepDays(),
            'maxMb' => PayslipImage::maxMb(),
        ]);
    }

    /**
     * The person, their union and branch, or where to send them instead.
     *
     * @return array{0: User, 1: Organisation, 2: ?Organisation}|RedirectResponse
     */
    private function context(Request $request): array|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $member = MemberAccess::member($user);
        if ($member !== null && in_array($member->status, [MemberStatus::Verified, MemberStatus::Retired], true)) {
            return redirect()->route('members.home');
        }
        // Back from "Your union is checking" or "could not confirm you": the union comes from the member row.
        if ($member !== null) {
            $this->join->resume($request, $member);
        }

        $union = $this->join->union($request);
        if ($union === null) {
            return redirect()->route('members.join.union');
        }

        $branches = $this->unions->branchesOf($union);
        $branchId = $this->join->get($request)['branch'];
        $branch = $branchId === null ? null : $branches->firstWhere('id', $branchId);
        if ($branches->isNotEmpty() && ! $branch instanceof Organisation) {
            return redirect()->route('members.join.union');
        }

        return [$user, $union, $branch instanceof Organisation ? $branch : null];
    }

    private function refused(Request $request, ProofRefused $refused, string $back): RedirectResponse
    {
        if ($refused->reason === ProofRefused::ALREADY_CONFIRMED) {
            return redirect()->route('members.home');
        }
        if ($refused->reason === ProofRefused::UNION_NOT_OPEN) {
            $this->join->forget($request);

            return redirect()->route('members.join.union')->withErrors(['union' => ProofMessages::refusal($refused)]);
        }
        if ($refused->reason === ProofRefused::PAYSLIP_OFF) {
            $back = 'members.join.prove';
        }

        return redirect()->route($back)
            ->withErrors([self::FORM_ERROR => ProofMessages::refusal($refused)])
            ->withInput($request->only('first_name', 'surname'));
    }

    private function next(Request $request, MemberVerification $verification): RedirectResponse
    {
        $request->session()->put(ConsentController::SESSION_KEY, $verification->id);
        $this->attachReferral($request, $verification);

        return redirect()->route('members.join.consent');
    }

    /**
     * Referrals (S3.19): the invite link's cookie is read once, after the proof was accepted, then forgotten.
     */
    private function attachReferral(Request $request, MemberVerification $verification): void
    {
        $code = ReferralCookie::code($request);
        if ($request->cookie(ReferralCookie::NAME) === null) {
            return;
        }
        ReferralCookie::forget();

        $member = Member::query()->withoutGlobalScope(OrgScope::class)->find($verification->member_id);
        if ($code !== null && $member instanceof Member) {
            $this->referrals->handle($member, $code);
        }
    }

    private static function payslipEnabled(Organisation $organisation): bool
    {
        return setting('members.verification.payslip_enabled', $organisation) === true;
    }

    private static function keepDays(): int
    {
        $days = setting('members.verification.payslip_retention_days');

        return is_int($days) && $days > 0 ? $days : 30;
    }
}
