<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers\Partner;

use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\Media;
use Modules\Core\Media\PrivateFileResponse;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\SaveBusinessField;
use Modules\Partners\Actions\SignPartnerAgreement;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Notifications\AgreementSignedCopy;
use Modules\Partners\Support\PartnerAccess;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The signed copy of the partner agreement in the portal (S4.23, ADR-042):
 * a 5-minute signed URL, for holders of partners.business.manage or
 * partners.agreements.sign at the tenant; a copy of another partner, one not
 * made yet or anyone else is 404. Always an attachment; audited.
 */
final class AgreementPdfController
{
    public function show(Request $request, Audit $audit): StreamedResponse
    {
        $user = $request->user();
        $partner = Filament::getTenant();
        abort_unless($user instanceof User && $partner instanceof Partner && self::mayDownload($user, $partner), 404);

        $ulid = $request->route('acceptance');
        $acceptance = is_string($ulid) ? AgreementAcceptance::query()->where('ulid', $ulid)
            ->where('acceptor_type', $partner->getMorphClass())->where('acceptor_id', $partner->id)->first() : null;
        $media = $acceptance?->pdf_media_id === null ? null : Media::query()->find($acceptance->pdf_media_id);
        $agreement = $acceptance === null ? null : Agreement::query()->find($acceptance->agreement_id);
        abort_unless($acceptance instanceof AgreementAcceptance && $media instanceof Media && $agreement instanceof Agreement, 404);

        self::audit($audit, $user, $partner, $agreement);

        return PrivateFileResponse::make($media, AgreementSignedCopy::fileName($agreement->version), inline: false);
    }

    public static function mayDownload(User $user, Partner $partner): bool
    {
        return PartnerAccess::allows($user, SaveBusinessField::PERMISSION, $partner)
            || PartnerAccess::allows($user, SignPartnerAgreement::PERMISSION, $partner);
    }

    /**
     * A 5-minute signed link to the copy for the partner portal.
     */
    public static function url(Partner $partner, AgreementAcceptance $acceptance): string
    {
        return URL::temporarySignedRoute('filament.partner.partners.agreements.pdf', now()->addMinutes(DocumentController::URL_MINUTES), [
            'tenant' => $partner->ulid,
            'acceptance' => $acceptance->ulid,
        ]);
    }

    public static function audit(Audit $audit, User $user, Partner $partner, Agreement $agreement): void
    {
        $audit->by($user)->record(PartnersAuditAction::AGREEMENT_DOWNLOADED, $partner, meta: [
            'partner' => $partner->ulid,
            'agreement' => $agreement->ulid,
            'version' => $agreement->version,
        ]);
    }
}
