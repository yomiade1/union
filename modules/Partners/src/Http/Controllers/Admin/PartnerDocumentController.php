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
use Modules\Partners\Enums\BankAccountStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Http\Controllers\Partner\DocumentController;
use Modules\Partners\Models\BankAccount;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\Requirement;
use Modules\Partners\Scopes\PartnerScope;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A partner's task document for platform staff (S4.12, ADR-041): behind the
 * admin panel's sign-in and a 5-minute signed URL, with the platform permission
 * partners.checks.view; anything else is 404. Always an attachment. A bank
 * account task serves the letter on the current bank account (S5.04).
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
        $mediaId = $row === null ? null : ($row->media_id ?? self::bankLetterId($row));
        $media = $mediaId === null ? null : Media::query()->find($mediaId);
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
     * The letter on the partner's current bank account, for its bank account task (S5.04).
     */
    public static function bankLetterId(PartnerRequirement $row): ?int
    {
        $type = $row->requirement_id === null ? null : Requirement::query()->whereKey($row->requirement_id)->toBase()->value('type');
        if ($type !== RequirementType::BankAccount->value) {
            return null;
        }
        $id = BankAccount::query()->where('owner_type', (new Partner)->getMorphClass())->where('owner_id', $row->partner_id)
            ->whereIn('status', BankAccountStatus::CURRENT)->value('media_id');

        return is_int($id) ? $id : null;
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
