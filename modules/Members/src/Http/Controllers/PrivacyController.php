<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\Media;
use Modules\Core\Media\PrivateFileResponse;
use Modules\Identity\Models\User;
use Modules\Members\Actions\BuildDataExport;
use Modules\Members\Actions\DeleteMemberAccount;
use Modules\Members\Actions\RequestCorrection;
use Modules\Members\Actions\RequestDataExport;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Data\CardView;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Exceptions\DataRequestRefused;
use Modules\Members\Models\DataRequest;
use Modules\Members\Models\Dependant;
use Modules\Members\Support\MemberAccess;
use Modules\Members\Support\MemberReauth;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Your data" (S3.20, prototype SCREENS.privacy, MEM-08): download my data,
 * who can see my data, ask for a correction, and (S3.21) delete my account. Downloading, asking for the file
 * asking for a correction and deleting need a fresh code check (MemberReauth). Open to
 * every signed-in person, whatever their standing: these are their rights.
 */
final class PrivacyController
{
    public const string HELP_KEY = 'members.privacy';

    public const string WHO_HELP_KEY = 'members.privacy.who';

    public const string CORRECT_HELP_KEY = 'members.privacy.correct';

    public const string DELETE_HELP_KEY = 'members.privacy.delete';

    public const string DOWNLOAD_NAME = 'my-data.json';

    /** Correction requests shown with their status and reply. */
    private const int SHOWN_REQUESTS = 5;

    public function show(Request $request): View
    {
        $user = self::user($request);
        $latest = DataRequest::query()->with('file')->where('user_id', $user->id)
            ->where('type', DataRequestType::Export)->latest('id')->first();
        $ready = $latest?->readyFile();

        return view('members::me.privacy', [
            'hasFamily' => self::hasFamily($user),
            'ready' => $ready instanceof Media ? $latest : null,
            'readyUntil' => $ready?->expires_at === null ? null : CardView::date($ready->expires_at),
            'making' => $latest !== null && $latest->status->isOpen(),
            'corrections' => DataRequest::query()->where('user_id', $user->id)->where('type', DataRequestType::Correct)
                ->latest('id')->limit(self::SHOWN_REQUESTS)->get(),
        ]);
    }

    public function who(): View
    {
        return view('members::me.who', [
            'payslipDays' => self::int('members.verification.payslip_retention_days', 30),
            'fileDays' => BuildDataExport::keepDays(),
            'requestDays' => RequestDataExport::requestDays(),
        ]);
    }

    public function export(Request $request, RequestDataExport $export): RedirectResponse
    {
        $user = self::user($request);
        if (($confirm = MemberReauth::require($request, '/app/me/data')) !== null) {
            return $confirm;
        }

        try {
            $export->handle($user);
        } catch (DataRequestRefused) {
            return redirect()->route('members.privacy')->with('toast', __('members.privacy.export_recent'));
        }

        return redirect()->route('members.privacy')->with('toast', __('members.privacy.requested'));
    }

    public function download(Request $request, Audit $audit, string $dataRequest): StreamedResponse|RedirectResponse
    {
        $user = self::user($request);
        // Looked up among the person's own requests only: anyone else's is 404.
        $row = DataRequest::query()->with('file')->where('user_id', $user->id)->where('ulid', $dataRequest)->first();
        abort_if($row === null || Gate::forUser($user)->denies('download', $row), 404);

        if (($confirm = MemberReauth::require($request, '/app/me/data/exports/'.$row->ulid)) !== null) {
            return $confirm;
        }

        $file = $row->readyFile();
        abort_unless($file instanceof Media, 404);
        $audit->by($user)->record(MembersAuditAction::DATA_REQUEST_DOWNLOADED, $row, meta: ['type' => $row->type->value]);

        return PrivateFileResponse::make($file, self::DOWNLOAD_NAME, false);
    }

    public function correct(Request $request): View|RedirectResponse
    {
        self::user($request);
        if (($confirm = MemberReauth::require($request, '/app/me/data/correct')) !== null) {
            return $confirm;
        }

        return view('members::me.correct', ['max' => RequestCorrection::MAX_LENGTH]);
    }

    public function storeCorrection(Request $request, RequestCorrection $correction): RedirectResponse
    {
        $user = self::user($request);
        if (($confirm = MemberReauth::require($request, '/app/me/data/correct')) !== null) {
            return $confirm;
        }

        $request->validate(
            ['details' => ['required', 'string', 'max:'.RequestCorrection::MAX_LENGTH]],
            ['details.required' => __('members.privacy.correct_empty'), 'details.max' => __('members.privacy.correct_long')],
        );

        try {
            $correction->handle($user, $request->string('details')->toString());
        } catch (DataRequestRefused) {
            return redirect()->route('members.privacy.correct')
                ->withErrors(['details' => __('members.privacy.too_many_open')])->withInput();
        }

        return redirect()->route('members.privacy')
            ->with('toast', __('members.privacy.correct_sent', ['days' => RequestDataExport::requestDays()]));
    }

    /** "Delete your account?" without JavaScript (S3.21); the sheet on Your data posts to the same route. */
    public function delete(Request $request): View|RedirectResponse
    {
        $user = self::user($request);
        if (($confirm = MemberReauth::require($request, '/app/me/data/delete')) !== null) {
            return $confirm;
        }

        return view('members::me.delete', ['hasFamily' => self::hasFamily($user)]);
    }

    public function destroy(Request $request, DeleteMemberAccount $delete): RedirectResponse
    {
        $user = self::user($request);
        if (($confirm = MemberReauth::require($request, '/app/me/data/delete')) !== null) {
            return $confirm;
        }

        $delete->handle($user, $request);

        // Prototype: the toast, then Welcome (which also clears the saved card, ADR-034).
        return redirect()->to('/welcome')->with('toast', __('members.delete.done'));
    }

    /** The member has family members who would lose member deals. */
    private static function hasFamily(User $user): bool
    {
        $member = MemberAccess::member($user);

        return $member !== null && Dependant::query()->where('member_id', $member->id)->live()->exists();
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private static function int(string $key, int $default): int
    {
        $value = setting($key);

        return is_int($value) && $value > 0 ? $value : $default;
    }
}
