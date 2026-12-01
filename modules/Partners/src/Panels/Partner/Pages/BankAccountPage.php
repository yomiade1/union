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
use Modules\Partners\Actions\CheckTaxNumber;
use Modules\Partners\Actions\SaveBankAccount;
use Modules\Partners\Actions\UploadBankLetter;
use Modules\Partners\Checks\CheckManager;
use Modules\Partners\Enums\BankAccountStatus;
use Modules\Partners\Models\BankAccount;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\DocumentFile;
use Modules\Partners\Support\PartnerAccess;

/**
 * Bank account (S4.17, PARTNERS §5 "Getting paid", ADR-043) at
 * /partner/{ulid}/bank-account: the newest account (bank, last 4 digits,
 * account name and the name result in words), the form (bank from the check
 * driver's list, or typed by hand when it lists none; account number; the
 * person's password again) and, when the name could not be checked or did not
 * match, the bank letter upload. Both forms are native posts to
 * BankAccountController, so the password never sits in Livewire state. The
 * full number is never shown. Needs partners.bank.manage at the tenant.
 */
final class BankAccountPage extends Page
{
    /** Marks the screen for the help system (rendered by SharedPanelSetup). */
    public const string HELP_KEY = 'partners.portal.bank_account';

    protected static ?string $slug = 'bank-account';

    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected string $view = 'partners::panels.partner.bank-account';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Partner && PartnerAccess::allows($user, SaveBankAccount::PERMISSION, $tenant);
    }

    public static function getNavigationGroup(): string
    {
        return __('partners.nav.business');
    }

    public static function getNavigationLabel(): string
    {
        return __('partners.bank.title');
    }

    public function getTitle(): string
    {
        return __('partners.bank.title');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $partner = Filament::getTenant();
        abort_unless($partner instanceof Partner, 404);
        $account = BankAccount::latestFor($partner);
        $bag = session('errors');
        $banks = [];
        foreach (app(CheckManager::class)->driver()->banks() as $code => $name) {
            $banks[(string) $code] = $name;
        }
        $row = SaveBankAccount::rowsOf($partner)->first();

        return [
            'account' => $account === null ? null : [
                'summary' => __('partners.bank.ending', ['bank' => $account->bank_name, 'last4' => $account->account_no_last4]),
                // The name the bank returned only once it matched (M4 close review): the page is not a lookup of
                // whose account a number is.
                'name' => $account->status === BankAccountStatus::Verified ? $account->account_name : null,
                'result' => self::result($account),
                'status' => $account->status->label(),
                'statusColor' => match ($account->status) {
                    BankAccountStatus::Verified => 'success',
                    BankAccountStatus::Review => 'info',
                    BankAccountStatus::Failed => 'danger',
                    default => 'warning',
                },
            ],
            'note' => $row?->note,
            'editable' => $partner->isEditable(),
            'banks' => $banks,
            'storeUrl' => route('filament.partner.partners.bank.store', ['tenant' => $partner->ulid]),
            'letter' => $account !== null && $partner->isEditable() && UploadBankLetter::takesLetter($account) ? [
                'action' => route('filament.partner.partners.bank.letter', ['tenant' => $partner->ulid]),
                'accept' => DocumentFile::accept(SaveBankAccount::LETTER_FORMATS),
                'hint' => __('partners.documents.hint', ['types' => DocumentFile::typeNames(SaveBankAccount::LETTER_FORMATS), 'mb' => SaveBankAccount::LETTER_MAX_MB]),
            ] : null,
            'problems' => $bag instanceof ViewErrorBag ? $bag->getBag('default') : new MessageBag,
            'oldBank' => old('bank'),
            'oldBankName' => old('bank_name'),
        ];
    }

    /**
     * The name result in words: match, close or no_match (null when the name was not checked).
     */
    private static function result(BankAccount $account): ?string
    {
        if ($account->name_score === null) {
            return null;
        }
        [$pass, $review] = CheckTaxNumber::thresholds();

        return $account->name_score >= $pass ? 'match' : ($account->name_score >= $review ? 'close' : 'no_match');
    }
}
