<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Models\MemberList;

/**
 * Throws away a ready or failed list (UNI-03): rows deleted, file expires now,
 * status discarded. A list in use cannot be discarded (a newer list replaces it).
 * Needs members.lists.manage at the list's organisation.
 */
final readonly class DiscardMemberList
{
    public const array FROM = [MemberListStatus::Ready, MemberListStatus::Failed];

    public function __construct(private ConnectionInterface $db, private Audit $audit) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, MemberList $list): void
    {
        if (! $actor->can('manage', $list)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $this->db->transaction(function () use ($actor, $list): void {
            $locked = MemberList::query()->lockForUpdate()->findOrFail($list->id);
            if (! in_array($locked->status, self::FROM, true)) {
                throw new LogicException('Only a ready or failed list can be discarded.');
            }

            $from = $locked->status;
            ActivateMemberList::purge($locked, CarbonImmutable::now());
            $locked->forceFill(['status' => MemberListStatus::Discarded])->save();
            $list->setRawAttributes($locked->getAttributes(), true);

            $this->audit->by($actor)->record(MembersAuditAction::LIST_DISCARDED, $locked, meta: [
                'list' => $locked->ulid,
                'status' => $from->value,
            ]);
        });
    }
}
