<?php

declare(strict_types=1);

namespace Modules\Partners\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\StorePrivateFile;
use Modules\Identity\Models\User;
use Modules\Partners\Agreements\AgreementPdf;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Notifications\AgreementSignedCopy;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Makes the PDF copy of a signature (S4.23, ADR-042), right after signing:
 * renders it (AgreementPdf), stores it on the private disk (purpose
 * agreement_copy, owned by the acceptance, never expires), sets the
 * acceptance's pdf_media_id (once: the table's trigger allows nothing else)
 * and emails it to the signer and to the partner's contact email (once when
 * they are the same address). A copy already made is never made again, so a
 * later brand change does not alter it.
 */
final class BuildAgreementPdf implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $acceptanceId)
    {
        $this->onQueue('bulk');
    }

    public function uniqueId(): string
    {
        return (string) $this->acceptanceId;
    }

    public function handle(AgreementPdf $pdf, StorePrivateFile $store): void
    {
        $acceptance = AgreementAcceptance::query()->find($this->acceptanceId);
        if ($acceptance === null || $acceptance->pdf_media_id !== null) {
            return;
        }

        $media = $store->handle($pdf->render($acceptance), 'application/pdf', 'pdf', MediaPurpose::AGREEMENT_COPY, owner: $acceptance);
        $set = AgreementAcceptance::query()->whereKey($acceptance->id)->whereNull('pdf_media_id')->update(['pdf_media_id' => $media->id]);
        if ($set !== 1) {
            // Another run got there first: keep its copy only.
            $media->deleteFile();
            $media->delete();

            return;
        }

        $this->send($acceptance, $media);
    }

    private function send(AgreementAcceptance $acceptance, Media $media): void
    {
        $agreement = Agreement::query()->find($acceptance->agreement_id);
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->find($acceptance->acceptor_id);
        if ($agreement === null || $partner === null) {
            return;
        }

        $notice = new AgreementSignedCopy($media, $agreement->version, $acceptance->created_at ?? now()->toImmutable());
        $signer = User::query()->find($acceptance->user_id);
        if ($signer !== null) {
            $signer->notify($notice);
        }

        $contact = mb_strtolower(trim($partner->contact_email));
        if ($contact !== '' && $contact !== mb_strtolower(trim((string) $signer?->email))) {
            Notification::route('mail', $partner->contact_email)->notify($notice);
        }
    }
}
