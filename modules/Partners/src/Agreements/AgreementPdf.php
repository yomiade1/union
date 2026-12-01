<?php

declare(strict_types=1);

namespace Modules\Partners\Agreements;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Traits\Localizable;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\PublishAgreement;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Scopes\PartnerScope;

/**
 * The PDF copy of a signed agreement (S4.23, ADR-013, ADR-042): the print view
 * in the signing locale (English where a text is not written) with the brand
 * as it is when the copy is made, the business's legal name (else its trading
 * name), version and start date, summary, full terms and the signature block
 * (typed name, Lagos date and time, the account's name and the acceptance
 * reference; never the address or browser). Dompdf runs with remote files,
 * PHP and JavaScript off, chrooted to the print view's folder, with its font
 * cache in storage/framework/dompdf and DejaVu Sans (₦ and tone marks), A4.
 */
final class AgreementPdf
{
    use Localizable;

    public const string VIEW = 'partners::pdf.agreement';

    public function html(AgreementAcceptance $acceptance): string
    {
        $agreement = Agreement::query()->findOrFail($acceptance->agreement_id);
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->withTrashed()->findOrFail($acceptance->acceptor_id);
        $user = User::query()->withTrashed()->find($acceptance->user_id);
        $locale = $acceptance->locale;

        return $this->withLocale($locale, fn (): string => view(self::VIEW, [
            'locale' => $locale,
            'brandName' => (string) brand('name'),
            'brandLegal' => (string) brand('legal_name'),
            'brandAddress' => (string) brand('address'),
            'business' => $partner->legal_name !== null && trim($partner->legal_name) !== '' ? $partner->legal_name : $partner->trading_name,
            'version' => $agreement->version,
            'effective' => $agreement->effective_at->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j F Y'),
            'summary' => AgreementText::render(AgreementText::summaryFor($agreement, $locale)),
            'body' => AgreementText::render(AgreementText::bodyFor($agreement, $locale)),
            'signedName' => $acceptance->signed_name,
            'signedAt' => ($acceptance->created_at ?? now()->toImmutable())->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j F Y, H:i'),
            'account' => $user === null ? '' : (string) $user->name,
            'reference' => $acceptance->ulid,
        ])->render());
    }

    /**
     * The PDF file's bytes.
     */
    public function render(AgreementAcceptance $acceptance): string
    {
        $cache = self::cacheDirectory();
        $options = new Options([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'chroot' => self::viewDirectory(),
            'fontDir' => $cache,
            'fontCache' => $cache,
            'tempDir' => $cache,
            'defaultFont' => 'DejaVu Sans',
            'defaultPaperSize' => 'a4',
        ]);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($this->html($acceptance), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    public static function cacheDirectory(): string
    {
        $path = storage_path('framework/dompdf');
        File::ensureDirectoryExists($path);

        return $path;
    }

    public static function viewDirectory(): string
    {
        return (string) realpath(__DIR__.'/../../resources/views/pdf');
    }
}
