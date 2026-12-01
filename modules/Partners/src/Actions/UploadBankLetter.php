<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\Media;
use Modules\Core\Media\MediaPurpose;
use Modules\Core\Media\StorePrivateFile;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\BankAccountStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Exceptions\DocumentRefused;
use Modules\Partners\Models\BankAccount;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\DocumentFile;
use Modules\Partners\Support\PartnerAccess;

/**
 * A letter from the bank for the newest bank account when its name could not
 * be checked (pending) or did not match (failed) (S4.17, ADR-043): someone
 * with partners.bank.manage while the partner is editable. PDF, JPG or PNG up
 * to 5 MB, stored privately with the account as owner. The account goes to
 * review and the bank account task is sent for a person to check (M5).
 */
final readonly class UploadBankLetter
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private StorePrivateFile $store,
        private SetRequirementStatus $status,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws DocumentRefused
     * @throws ValidationException `account` (not editable, or no account waiting for a letter)
     */
    public function handle(User $actor, Partner $partner, UploadedFile $file): Media
    {
        if (! PartnerAccess::allows($actor, SaveBankAccount::PERMISSION, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if (! $partner->isEditable()) {
            throw ValidationException::withMessages(['account' => __('partners.bank.errors.live')]);
        }
        $account = BankAccount::latestFor($partner);
        if ($account === null || ! self::takesLetter($account)) {
            throw ValidationException::withMessages(['account' => __('partners.bank.errors.no_letter')]);
        }

        $document = DocumentFile::fromUpload($file, SaveBankAccount::LETTER_FORMATS, SaveBankAccount::LETTER_MAX_MB);

        return $this->db->transaction(function () use ($actor, $partner, $account, $document): Media {
            $media = $this->store->handle(
                $document->contents,
                $document->mime,
                $document->extension,
                MediaPurpose::PARTNER_DOCUMENT,
                owner: $account,
                width: $document->width,
                height: $document->height,
            );

            $account->forceFill(['media_id' => $media->id, 'status' => BankAccountStatus::Review])->save();
            foreach (SaveBankAccount::rowsOf($partner) as $row) {
                if ($row->status !== RequirementStatus::Waived) {
                    $this->status->handle($row, RequirementStatus::Submitted, $actor, '');
                }
            }

            $this->audit->by($actor)->record(PartnersAuditAction::BANK_LETTER_UPLOADED, $partner, meta: [
                'partner' => $partner->ulid,
                'media' => $media->ulid,
                'last4' => $account->account_no_last4,
            ]);

            return $media;
        });
    }

    /**
     * An account takes a letter while its name is unchecked (pending) or did not match (failed), and has none yet.
     */
    public static function takesLetter(BankAccount $account): bool
    {
        return $account->media_id === null && in_array($account->status, [BankAccountStatus::Pending, BankAccountStatus::Failed], true);
    }
}
