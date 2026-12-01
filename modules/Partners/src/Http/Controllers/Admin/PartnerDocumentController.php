<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\Media;
use Modules\Core\Media\PrivateFileResponse;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Http\Controllers\Partner\DocumentController;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Scopes\PartnerScope;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A partner's task document for platform staff (S4.12, ADR-041): behind the
 * admin panel's sign-in and a 5-minute signed URL, with the platform permission
 * partners.checks.view; anything else is 404. Always an attachment.
 */
final class PartnerDocumentController
{
    public const string PERMISSION = 'partners.checks.view';

    public function show(Request $request, Audit $audit): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can(self::PERMISSION), 404);

        $ulid = $request->route('requirement');
        $row = is_string($ulid) ? PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)->where('ulid', $ulid)->first() : null;
        $media = $row?->media_id === null ? null : Media::query()->find($row->media_id);
        $partner = $row === null ? null : Partner::query()->withoutGlobalScope(PartnerScope::class)->find($row->partner_id);
        abort_unless($row instanceof PartnerRequirement && $media instanceof Media && $partner instanceof Partner, 404);

        $audit->by($user)->record(PartnersAuditAction::DOCUMENT_DOWNLOADED, $partner, meta: [
            'partner' => $partner->ulid,
            'requirement' => $row->requirement_key,
            'media' => $media->ulid,
        ]);

        return PrivateFileResponse::make($media, DocumentController::downloadName($row, $media), inline: false);
    }

    /**
     * A 5-minute signed link for staff.
     */
    public static function url(PartnerRequirement $row): string
    {
        return URL::temporarySignedRoute('filament.admin.partners.documents.staff', now()->addMinutes(DocumentController::URL_MINUTES), [
            'requirement' => $row->ulid,
        ]);
    }
}
