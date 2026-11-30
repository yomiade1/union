<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Core\Audit\Audit;
use Modules\Identity\Actions\SignOutMember;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\Device;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Events\AccountDeleted;
use Modules\Members\Models\DataRequest;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberVerification;
use Modules\Members\Support\MemberAccess;
use Modules\Orgs\Scopes\OrgScope;

/**
 * "Delete my account" (S3.21, MEM-08, ADR-036): the account stops working at
 * once (status `deleted`, every device signed out, family access ended and
 * joined referrals voided by the AccountDeleted listeners), and a `delete`
 * data request is recorded for AnonymiseDeletedAccounts, which removes the
 * personal details within the promised days. The controller asks for a fresh
 * code check (MemberReauth) before calling this.
 */
final readonly class DeleteMemberAccount
{
    public const string REASON_MEMBER = 'member';

    public const string REASON_INACTIVE = 'inactive';

    private const int REMEMBER_LENGTH = 60;

    public function __construct(private ConnectionInterface $db, private Audit $audit, private SignOutMember $signOut) {}

    /** The member's own request: closes the account, then signs out this browser. */
    public function handle(User $user, Request $request): DataRequest
    {
        $deletion = $this->close($user, $user, self::REASON_MEMBER);
        $this->signOut->handle($request);

        return $deletion;
    }

    /**
     * Closes the account without a browser (also used for inactive accounts, by `system`).
     */
    public function close(User $user, User|string $actor, string $reason): DataRequest
    {
        $deletion = $this->db->transaction(function () use ($user, $actor, $reason): DataRequest {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $now = CarbonImmutable::now();

            $locked->status = UserStatus::Deleted;
            $locked->setRememberToken(Str::random(self::REMEMBER_LENGTH));
            $locked->save();
            $user->setRawAttributes($locked->getAttributes(), true);

            Device::query()->where('user_id', $locked->id)
                ->where(fn ($query) => $query->whereNull('signed_out_at')->orWhereNotNull('token_hash'))
                ->update(['signed_out_at' => $now, 'token_hash' => null, 'updated_at' => $now]);

            // The union stops seeing an open proof (and its photo) at once.
            $memberId = Member::query()->withoutGlobalScope(OrgScope::class)->where('user_id', $locked->id)->value('id');
            if (is_int($memberId)) {
                MemberVerification::withdrawOpenFor($memberId);
            }

            $deletion = new DataRequest;
            $deletion->forceFill([
                'user_id' => $locked->id,
                'type' => DataRequestType::Delete,
                'status' => DataRequestStatus::Received,
                'due_at' => $now->addDays(RequestDataExport::requestDays()),
            ])->save();

            $this->audit->by($actor)->record(MembersAuditAction::ACCOUNT_DELETION_REQUESTED, $locked, meta: ['reason' => $reason]);

            return $deletion;
        });

        MemberAccess::forget($user);
        AccountDeleted::dispatch($user->id);

        return $deletion;
    }
}
