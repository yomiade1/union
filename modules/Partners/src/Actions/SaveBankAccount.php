<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Security\Hasher;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Hashing\Hasher as PasswordHasher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Roles;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Checks\CheckManager;
use Modules\Partners\Checks\CheckStatus;
use Modules\Partners\Enums\BankAccountStatus;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\BankAccount;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerCheck;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Notifications\BankAccountChanged;
use Modules\Partners\Support\PartnerAccess;
use SensitiveParameter;

/**
 * Saves a partner's bank account (S4.17, PARTNERS §5 "Getting paid",
 * ADR-043, THREAT-MODEL T12). Someone with partners.bank.manage at the
 * partner, with their password typed again, while the partner is editable
 * (after going live the change waits for M7: owner only, cooling-off, payouts
 * held). The number must be 10 digits (NUBAN). The account name is looked up
 * through the identity-check driver and matched to the legal or trading name:
 * verified at or above partners.checks.name_pass (the bank account task
 * passes), review from partners.checks.name_review (sent for a person to
 * check), else failed (the task fails with a note and the bank letter upload).
 * When the lookup cannot run, or there is no bank list to choose from, the
 * account is pending and the task asks for a letter from the bank
 * (UploadBankLetter). The current account is replaced: one current account at
 * a time. The number is stored encrypted with a keyed hash and the last 4
 * digits; only the last 4 appear in the audit, the logs and the email that
 * goes, after commit, to everyone who can change the account and to the
 * contact email.
 */
final readonly class SaveBankAccount
{
    public const string PERMISSION = 'partners.bank.manage';

    /** The bank letter upload: formats and size in MB (the plan's fixed rule; bank_account requirements have no rules). */
    public const array LETTER_FORMATS = ['pdf', 'jpeg', 'png'];

    public const int LETTER_MAX_MB = 5;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private PasswordHasher $passwords,
        private CheckManager $checks,
        private RunCheck $run,
        private SetRequirementStatus $status,
    ) {}

    /**
     * @param  string  $bankCode  a code from the driver's bank list; ignored when the list is empty
     * @param  string|null  $bankName  the bank typed by hand, needed only when the driver lists no banks
     *
     * @throws AuthorizationException
     * @throws ValidationException `bank`, `bank_name`, `number`, `password` or `account` (not editable)
     */
    public function handle(
        User $actor,
        Partner $partner,
        string $bankCode,
        #[SensitiveParameter] string $accountNo,
        #[SensitiveParameter] string $password,
        ?string $bankName = null,
    ): BankAccount {
        if (! PartnerAccess::allows($actor, self::PERMISSION, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if (! $partner->isEditable()) {
            throw ValidationException::withMessages(['account' => __('partners.bank.errors.live')]);
        }

        [$code, $bank] = $this->bank($bankCode, $bankName);
        $number = (string) preg_replace('/[\s-]+/', '', $accountNo);
        if (preg_match('/^\d{10}$/', $number) !== 1) {
            throw ValidationException::withMessages(['number' => __('partners.bank.errors.number')]);
        }
        if ($actor->password === null || ! $this->passwords->check($password, $actor->password)) {
            throw ValidationException::withMessages(['password' => __('partners.bank.errors.password')]);
        }

        $check = $code === null ? null : $this->run->handle($actor, $partner, CheckType::BankAccount, new CheckInput(
            $number,
            bankCode: $code,
            name: $partner->legal_name !== null && trim($partner->legal_name) !== '' ? $partner->legal_name : $partner->trading_name,
        ));
        [$pass, $review] = CheckTaxNumber::thresholds();
        $score = $check?->status === CheckStatus::Found ? $check->name_score : null;
        $status = match (true) {
            $check === null, $check->status === CheckStatus::Unavailable => BankAccountStatus::Pending,
            $check->status === CheckStatus::NotFound => BankAccountStatus::Failed,
            ($score ?? 0) >= $pass => BankAccountStatus::Verified,
            ($score ?? 0) >= $review => BankAccountStatus::Review,
            default => BankAccountStatus::Failed,
        };
        $last4 = substr($number, -4);

        $account = $this->db->transaction(function () use ($actor, $partner, $code, $bank, $number, $last4, $check, $score, $status): BankAccount {
            // Lock the owner so two saves cannot both find no current account.
            Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->first();
            BankAccount::query()->where('owner_type', $partner->getMorphClass())->where('owner_id', $partner->id)
                ->where('status', '!=', BankAccountStatus::Replaced->value)
                ->update(['status' => BankAccountStatus::Replaced->value, 'updated_at' => now()]);

            $account = new BankAccount;
            $account->forceFill([
                'owner_type' => $partner->getMorphClass(),
                'owner_id' => $partner->id,
                'bank_code' => $code,
                'bank_name' => $bank,
                'account_no' => $number,
                'account_no_hash' => Hasher::hash($number, 'bank_account_no'),
                'account_no_last4' => $last4,
                'account_name' => $check?->status === CheckStatus::Found ? self::accountName($check) : null,
                'name_score' => $score,
                'status' => $status,
                'verified_at' => $status === BankAccountStatus::Verified ? now() : null,
                'check_id' => $check?->id,
                'created_by_user_id' => $actor->id,
            ])->save();

            foreach (self::rowsOf($partner) as $row) {
                $this->updateRow($actor, $row, $status, $check);
            }

            $this->audit->by($actor)->record(PartnersAuditAction::BANK_ACCOUNT_SAVED, $partner, meta: [
                'partner' => $partner->ulid,
                'status' => $status->value,
                'score' => $score,
                'last4' => $last4,
            ]);

            return $account;
        });

        // After the transaction above has committed.
        $this->tell($partner, $bank, $last4);

        return $account;
    }

    /**
     * The applying bank account task rows of the partner.
     *
     * @return Collection<int, PartnerRequirement>
     */
    public static function rowsOf(Partner $partner): Collection
    {
        return PartnerRequirement::query()
            ->where('partner_id', $partner->id)
            ->where('applies', true)
            ->whereIn('requirement_id', fn ($query) => $query->select('id')->from('requirements')->where('type', RequirementType::BankAccount->value))
            ->get();
    }

    /**
     * Active partner accounts holding partners.bank.manage at the partner (owners and Partner finance).
     *
     * @return Collection<int, User>
     */
    public static function peopleWhoCanChange(Partner $partner): Collection
    {
        return User::query()
            ->where('type', UserType::Partner)
            ->where('status', UserStatus::Active)
            ->whereIn('id', fn ($query) => $query->select('partner_user.user_id')->from('partner_user')
                ->join('roles', 'roles.id', '=', 'partner_user.role_id')
                ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'roles.id')
                ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->where('partner_user.partner_id', $partner->id)
                ->where('partner_user.status', PartnerUserStatus::Active->value)
                ->where('roles.context', RoleContext::Partner->value)
                ->where('permissions.guard_name', Roles::GUARD)
                ->where('permissions.name', self::PERMISSION))
            ->get();
    }

    /**
     * The chosen bank as [code, name]: a code from the driver's list, or (no list) a name typed by hand with no code.
     *
     * @return array{0: string|null, 1: string}
     *
     * @throws ValidationException
     */
    private function bank(string $bankCode, ?string $bankName): array
    {
        $banks = $this->checks->driver()->banks();
        if ($banks === []) {
            $name = trim((string) $bankName);
            if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
                throw ValidationException::withMessages(['bank_name' => __('partners.bank.errors.bank_name')]);
            }

            return [null, $name];
        }

        foreach ($banks as $code => $name) {
            if ((string) $code === $bankCode) {
                return [(string) $code, mb_substr($name, 0, 100)];
            }
        }

        throw ValidationException::withMessages(['bank' => __('partners.bank.errors.bank')]);
    }

    private function updateRow(User $actor, PartnerRequirement $row, BankAccountStatus $status, ?PartnerCheck $check): void
    {
        $row->forceFill(['check_id' => $check?->id]);
        if ($row->status === RequirementStatus::Waived) {
            $row->save();

            return;
        }

        match ($status) {
            BankAccountStatus::Verified => $this->status->handle($row->forceFill(['fallback' => false]), RequirementStatus::Passed, $actor, ''),
            BankAccountStatus::Review => $this->status->handle($row->forceFill(['fallback' => false]), RequirementStatus::Submitted, $actor, ''),
            BankAccountStatus::Failed => $this->status->handle($row->forceFill(['fallback' => true]), RequirementStatus::Failed, $actor,
                (string) __($check?->status === CheckStatus::NotFound ? 'partners.bank.not_found' : 'partners.bank.mismatch')),
            default => $this->status->handle($row->forceFill(['fallback' => true]), RequirementStatus::Missing, $actor, (string) __('partners.bank.fallback_note')),
        };
    }

    private static function accountName(PartnerCheck $check): ?string
    {
        $name = $check->result['account_name'] ?? null;

        return is_string($name) && trim($name) !== '' ? mb_substr(trim($name), 0, 150) : null;
    }

    /**
     * Emails everyone who can change the account, and the contact email (once each).
     */
    private function tell(Partner $partner, string $bank, string $last4): void
    {
        $notice = new BankAccountChanged($partner->trading_name, $bank, $last4);
        $people = self::peopleWhoCanChange($partner);
        Notification::send($people, $notice);

        $contact = mb_strtolower(trim($partner->contact_email));
        if ($contact !== '' && ! $people->contains(fn (User $user): bool => mb_strtolower((string) $user->email) === $contact)) {
            Notification::route('mail', $partner->contact_email)->notify($notice);
        }
    }
}
