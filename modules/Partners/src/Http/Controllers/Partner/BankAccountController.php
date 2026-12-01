<?php

declare(strict_types=1);

namespace Modules\Partners\Http\Controllers\Partner;

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\SaveBankAccount;
use Modules\Partners\Actions\UploadBankLetter;
use Modules\Partners\Enums\BankAccountStatus;
use Modules\Partners\Exceptions\DocumentRefused;
use Modules\Partners\Models\Partner;
use Modules\Partners\Panels\Partner\Pages\BankAccountPage;
use Modules\Partners\Support\PartnerAccess;

/**
 * The Bank account page's native forms (S4.17, ADR-043, ADR-033): saving an
 * account (with the password typed again, so it is posted once and never kept
 * in page state) and uploading a bank letter. Both need partners.bank.manage
 * at the tenant and are limited by `throttle:bank-account` per person. The
 * password and the account number are never flashed back to the form.
 */
final class BankAccountController
{
    public function store(Request $request, SaveBankAccount $save): RedirectResponse
    {
        [$user, $partner] = $this->context($request);
        $back = redirect()->to(BankAccountPage::getUrl(panel: 'partner', tenant: $partner));

        try {
            $account = $save->handle(
                $user,
                $partner,
                self::text($request, 'bank'),
                self::text($request, 'number'),
                self::text($request, 'password'),
                $request->has('bank_name') ? self::text($request, 'bank_name') : null,
            );
        } catch (AuthorizationException) {
            abort(403);
        } catch (ValidationException $e) {
            return $back->withErrors($e->errors())->withInput($request->only('bank', 'bank_name'));
        }

        $notice = Notification::make()->title(__('partners.bank.saved.'.$account->status->value));
        ($account->status === BankAccountStatus::Failed ? $notice->danger() : $notice->success())->send();

        return $back;
    }

    public function letter(Request $request, UploadBankLetter $upload): RedirectResponse
    {
        [$user, $partner] = $this->context($request);
        $back = redirect()->to(BankAccountPage::getUrl(panel: 'partner', tenant: $partner));

        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            return $back->withErrors(['file' => __('partners.documents.errors.file')]);
        }

        try {
            $upload->handle($user, $partner, $file);
        } catch (AuthorizationException) {
            abort(403);
        } catch (DocumentRefused $e) {
            return $back->withErrors(['file' => $e->message()]);
        } catch (ValidationException $e) {
            return $back->withErrors($e->errors());
        }

        Notification::make()->success()->title(__('partners.bank.letter_uploaded'))->send();

        return $back;
    }

    /**
     * @return array{0: User, 1: Partner}
     */
    private function context(Request $request): array
    {
        $user = $request->user();
        $partner = Filament::getTenant();
        abort_unless($user instanceof User && $partner instanceof Partner, 404);
        abort_unless(PartnerAccess::allows($user, SaveBankAccount::PERMISSION, $partner), 403);

        return [$user, $partner];
    }

    private static function text(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) ? $value : '';
    }
}
