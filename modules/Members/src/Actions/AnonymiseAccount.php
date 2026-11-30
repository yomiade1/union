<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\Media;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\SignInCode;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Enums\DependantStatus;
use Modules\Members\Enums\MemberStatus;
use Modules\Members\Enums\ReferralStatus;
use Modules\Members\Enums\ReferralVoid;
use Modules\Members\Models\Consent;
use Modules\Members\Models\DataRequest;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Models\Referral;
use Modules\Orgs\Scopes\OrgScope;

/**
 * Removes a deleted account's personal details (S3.21, ADR-036, SECURITY §6),
 * in one transaction. The user row, the member ID and the card number stay as
 * pseudonymous references (audit rows and, from M6, money records point at
 * them); audit rows are never changed and hold no personal data. Safe to
 * repeat: an account already anonymised (soft-deleted) is left alone.
 */
final readonly class AnonymiseAccount
{
    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    public function handle(User $user): void
    {
        $this->db->transaction(function () use ($user): void {
            $locked = User::withTrashed()->lockForUpdate()->findOrFail($user->id);
            if ($locked->trashed()) {
                return;
            }
            $now = CarbonImmutable::now();
            $phoneHash = $locked->phone_hash;

            $locked->forceFill([
                'name' => null,
                'email' => null,
                'phone_e164' => null,
                'phone_hash' => null,
                'app_pin_hash' => null,
                'remember_token' => null,
                'locale' => self::defaultLocale(),
                'status' => UserStatus::Deleted,
            ])->save();
            $locked->delete();

            $member = Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $locked->id)->lockForUpdate()->first();
            $verificationIds = [];
            if ($member instanceof Member) {
                $member->forceFill([
                    'staff_no' => null,
                    'staff_no_hash' => null,
                    'surname' => null,
                    'referral_code' => null,
                    'meta' => [],
                    'status' => MemberStatus::Lapsed,
                ])->save();

                $verificationIds = MemberVerification::query()->withoutGlobalScope(OrgScope::class)
                    ->where('member_id', $member->id)->pluck('id')->all();
                MemberVerification::query()->withoutGlobalScope(OrgScope::class)->whereKey($verificationIds)
                    ->whereNotNull('note')->update(['note' => null, 'updated_at' => $now]);
                // The union's list row holds an encrypted copy of the staff number and names: unlink it.
                MemberVerification::query()->withoutGlobalScope(OrgScope::class)->whereKey($verificationIds)
                    ->whereNotNull('member_list_row_id')->update(['member_list_row_id' => null, 'updated_at' => $now]);

                // Family members the member added: the rows stay, without the name or the number.
                Dependant::query()->where('member_id', $member->id)->get()
                    ->each(fn (Dependant $dependant) => self::clearDependant($dependant, $now));
            }

            // Rows where the person was someone's family member.
            Dependant::query()->where('user_id', $locked->id)->get()
                ->each(fn (Dependant $dependant) => self::clearDependant($dependant, $now, true));

            $requestIds = DataRequest::query()->where('user_id', $locked->id)->pluck('id')->all();

            // Payslip photos and export files: expired now, removed by PurgeExpiredMedia.
            Media::query()
                ->where(function ($query) use ($verificationIds, $requestIds): void {
                    $query->where(fn ($q) => $q->where('owner_type', (new MemberVerification)->getMorphClass())->whereIn('owner_id', $verificationIds))
                        ->orWhere(fn ($q) => $q->where('owner_type', (new DataRequest)->getMorphClass())->whereIn('owner_id', $requestIds));
                })
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', $now))
                ->update(['expires_at' => $now, 'updated_at' => $now]);

            Device::query()->where('user_id', $locked->id)->delete();
            // Stored sessions keep the address and the User-Agent (database session driver).
            $this->db->table(self::sessionTable())->where('user_id', $locked->id)->delete();
            SignInCode::query()->where('user_id', $locked->id)
                ->when(is_string($phoneHash), fn ($query) => $query->orWhere('phone_hash', $phoneHash))->delete();
            $this->db->table('notifications')
                ->where('notifiable_type', $locked->getMorphClass())->where('notifiable_id', $locked->id)->delete();
            // Consents refuse updates, not deletes: proof is no longer needed once nothing is sent.
            Consent::query()->where('user_id', $locked->id)->delete();

            // A referral the person joined through can no longer be confirmed.
            Referral::query()->where('referred_user_id', $locked->id)->where('status', ReferralStatus::Joined)
                ->update(['status' => ReferralStatus::Void, 'void_reason' => ReferralVoid::AccountDeleted, 'updated_at' => $now]);

            DataRequest::query()->whereKey($requestIds)->update(['details' => null, 'note' => null, 'updated_at' => $now]);
            DataRequest::query()->whereKey($requestIds)->where('type', DataRequestType::Delete)
                ->whereIn('status', [DataRequestStatus::Received, DataRequestStatus::InProgress])
                ->update(['status' => DataRequestStatus::Completed, 'completed_at' => $now, 'updated_at' => $now]);

            $this->audit->by('system')->record(MembersAuditAction::ACCOUNT_ANONYMISED, $locked);
        });
    }

    private static function clearDependant(Dependant $dependant, CarbonImmutable $now, bool $asFamilyMember = false): void
    {
        $dependant->forceFill([
            'name' => '',
            // Not nullable: a random value that matches no phone.
            'phone_hash' => hash('sha256', random_bytes(32)),
            'status' => DependantStatus::Removed,
            'removed_at' => $dependant->removed_at ?? $now,
        ]);
        if ($asFamilyMember) {
            $dependant->user_id = null;
        }
        $dependant->save();
    }

    private static function sessionTable(): string
    {
        $table = config('session.table');

        return is_string($table) && $table !== '' ? $table : 'sessions';
    }

    private static function defaultLocale(): string
    {
        $locale = config('app.locale');

        return is_string($locale) && $locale !== '' ? $locale : 'en';
    }
}
