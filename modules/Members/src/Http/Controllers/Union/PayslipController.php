<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers\Union;

use Illuminate\Http\Request;
use Modules\Core\Media\Media;
use Modules\Core\Media\PrivateFileResponse;
use Modules\Identity\Models\User;
use Modules\Members\Models\MemberVerification;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgAccess;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shows a payslip photo to a union admin who can decide the member (ADR-033,
 * SECURITY §4): behind a 5-minute signed URL that the review page makes, with
 * members.approvals.manage at the verification's organisation. Anything else,
 * including a verification outside the tenant or a photo already deleted, is 404.
 */
final class PayslipController
{
    public const int URL_MINUTES = 5;

    public const string DOWNLOAD_NAME = 'payslip.webp';

    public function show(Request $request): StreamedResponse
    {
        // Looked up here (the panel's tenant group binds no models), inside the tenant's OrgScope.
        $ulid = $request->route('verification');
        $verification = is_string($ulid) ? MemberVerification::query()->where('ulid', $ulid)->first() : null;
        abort_unless($verification instanceof MemberVerification, 404);

        $user = $request->user();
        $organisation = $verification->organisation;
        abort_unless($user instanceof User && $organisation instanceof Organisation, 404);
        abort_unless(OrgAccess::allows($user, 'members.approvals.manage', $organisation), 404);

        $media = $verification->evidence;
        abort_unless($media instanceof Media && ($media->expires_at === null || $media->expires_at->isFuture()), 404);

        return PrivateFileResponse::make($media, self::DOWNLOAD_NAME, inline: true);
    }
}
