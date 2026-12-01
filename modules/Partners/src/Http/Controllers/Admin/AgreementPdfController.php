<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\Media;
use Modules\Core\Media\PrivateFileResponse;
use Modules\Identity\Models\User;
use Modules\Partners\Http\Controllers\Partner\AgreementPdfController as PartnerAgreementPdfController;
use Modules\Partners\Http\Controllers\Partner\DocumentController;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Notifications\AgreementSignedCopy;
use Modules\Partners\Scopes\PartnerScope;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A partner's signed agreement copy for platform staff (S4.23, ADR-042):
 * behind the admin panel's sign-in and a 5-minute signed URL, with the
 * platform permission partners.partners.view; anything else is 404. Always
 * an attachment; audited.
 */
final class AgreementPdfController
{
    public const string PERMISSION = 'partners.partners.view';

    public function show(Request $request, Audit $audit): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can(self::PERMISSION), 404);

        $ulid = $request->route('acceptance');
        $acceptance = is_string($ulid) ? AgreementAcceptance::query()->where('ulid', $ulid)->first() : null;
        $media = $acceptance?->pdf_media_id === null ? null : Media::query()->find($acceptance->pdf_media_id);
        $agreement = $acceptance === null ? null : Agreement::query()->find($acceptance->agreement_id);
        $partner = $acceptance === null || $acceptance->acceptor_type !== (new Partner)->getMorphClass() ? null
            : Partner::query()->withoutGlobalScope(PartnerScope::class)->find($acceptance->acceptor_id);
        abort_unless($media instanceof Media && $agreement instanceof Agreement && $partner instanceof Partner, 404);

        PartnerAgreementPdfController::audit($audit, $user, $partner, $agreement);

        return PrivateFileResponse::make($media, AgreementSignedCopy::fileName($agreement->version), inline: false);
    }

    /**
     * A 5-minute signed link for staff.
     */
    public static function url(AgreementAcceptance $acceptance): string
    {
        return URL::temporarySignedRoute('filament.admin.partners.agreements.staff_pdf', now()->addMinutes(DocumentController::URL_MINUTES), [
            'acceptance' => $acceptance->ulid,
        ]);
    }
}
