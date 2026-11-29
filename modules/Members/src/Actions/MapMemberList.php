<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use LogicException;
use Modules\Identity\Models\User;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Jobs\ProcessMemberList;
use Modules\Members\Lists\ListMapping;
use Modules\Members\Models\MemberList;

/**
 * Saves which column holds each field and starts processing (UNI-03). Only an
 * `uploaded` list can be mapped, once. Needs members.lists.manage there.
 */
final readonly class MapMemberList
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, MemberList $list, ListMapping $mapping): void
    {
        if (! $actor->can('manage', $list)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $this->db->transaction(function () use ($list, $mapping): void {
            $locked = MemberList::query()->lockForUpdate()->findOrFail($list->id);
            if ($locked->status !== MemberListStatus::Uploaded) {
                throw new LogicException('Only an uploaded list can be mapped.');
            }

            $locked->forceFill(['mapping' => $mapping->toArray(), 'status' => MemberListStatus::Processing])->save();
            $list->setRawAttributes($locked->getAttributes(), true);

            ProcessMemberList::dispatch($locked->id)->afterCommit();
        });
    }
}
