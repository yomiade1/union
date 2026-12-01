<?php

declare(strict_types=1);

namespace Modules\Partners\Panels\Partner\Pages;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\PublishAgreement;
use Modules\Partners\Actions\SignPartnerAgreement;
use Modules\Partners\Agreements\Agreements;
use Modules\Partners\Agreements\AgreementText;
use Modules\Partners\Enums\AgreementType;
use Modules\Partners\Http\Controllers\Partner\AgreementPdfController;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PartnerAccess;

/**
 * Partner agreement (S4.23, PTR-06, PARTNERS §5 Stage 4) at
 * /partner/{ulid}/agreement: the version in force with its start date; when
 * signed, who signed and when, with a 5-minute link to the signed copy for
 * holders of partners.business.manage or partners.agreements.sign; the plain
 * summary first, then the full terms in a native <details>; an upcoming
 * version's start date and "what changed". The signing form (a native post to
 * AgreementController) is shown for each unsigned version to holders of
 * partners.agreements.sign; others are told only an owner can sign. Open to
 * anyone with portal access at the tenant.
 */
final class AgreementPage extends Page
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.agreement';

    protected static ?string $slug = 'agreement';

    protected static ?int $navigationSort = 40;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected string $view = 'partners::panels.partner.agreement';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Partner && PartnerAccess::allows($user, PartnerAccess::PORTAL_ACCESS, $tenant);
    }

    public static function getNavigationGroup(): string
    {
        return __('partners.nav.business');
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.agreement.nav');
    }

    public function getTitle(): string
    {
        return __('partners.agreement.title');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $partner = Filament::getTenant();
        $user = auth()->user();
        abort_unless($partner instanceof Partner && $user instanceof User, 404);
        $agreements = app(Agreements::class);
        $current = $agreements->current(AgreementType::Partner);
        $upcoming = $agreements->upcoming(AgreementType::Partner);
        $bag = session('errors');

        return [
            'business' => $partner->trading_name,
            'canSign' => PartnerAccess::allows($user, SignPartnerAgreement::PERMISSION, $partner),
            'current' => $current === null ? null : $this->version($partner, $user, $current),
            'upcoming' => $upcoming === null ? null : $this->version($partner, $user, $upcoming),
            'signUrl' => route('filament.partner.partners.agreements.sign', ['tenant' => $partner->ulid]),
            'problems' => $bag instanceof ViewErrorBag ? $bag->getBag('default') : new MessageBag,
            'oldAgreement' => old('agreement'),
            'oldName' => old('signed_name'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function version(Partner $partner, User $user, Agreement $agreement): array
    {
        $locale = app()->getLocale();
        $signed = app(Agreements::class)->signedBy($partner, $agreement);

        return [
            'ulid' => $agreement->ulid,
            'version' => $agreement->version,
            'date' => self::date($agreement),
            'summary' => AgreementText::render(AgreementText::summaryFor($agreement, $locale)),
            'body' => AgreementText::render(AgreementText::bodyFor($agreement, $locale)),
            'changes' => trim(AgreementText::changesFor($agreement, $locale)) === '' ? null : AgreementText::render(AgreementText::changesFor($agreement, $locale)),
            'signed' => $signed === null ? null : [
                'line' => __('partners.agreement.signed', [
                    'name' => $signed->signed_name,
                    'date' => ($signed->created_at ?? now()->toImmutable())->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j F Y'),
                ]),
                'copy' => ! AgreementPdfController::mayDownload($user, $partner) ? null
                    : ($signed->pdf_media_id === null ? false : AgreementPdfController::url($partner, $signed)),
            ],
        ];
    }

    private static function date(Agreement $agreement): string
    {
        return $agreement->effective_at->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j F Y');
    }
}
