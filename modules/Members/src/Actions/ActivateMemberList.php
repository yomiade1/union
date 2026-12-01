<?php

declare(strict_types=1);

namespace Modules\Members\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Core\Media\Media;
use Modules\Identity\Models\User;
use Modules\Members\Audit\MembersAuditAction;
use Modules\Members\Enums\MemberListStatus;
use Modules\Members\Jobs\RematchAfterListChange;
use Modules\Members\Models\MemberList;

/**
 * Puts a ready list into use for its organisation (UNI-03, ADR-031). The list in
 * use before it is replaced: its rows are deleted at once and its file expires
 * now (SECURITY §6). At most one list per organisation is active (a partial
 * unique index). After commit the people waiting for the list are re-matched.
 * Needs members.lists.manage at the list's organisation.
 */
final readonly class ActivateMemberList
{
    public const int DELETE_CHUNK = 1000;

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
            // Every list of the organisation, so two activations there run one after the other.
            $lists = MemberList::query()->where('organisation_id', $list->organisation_id)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $locked = $lists->get($list->id);
            if (! $locked instanceof MemberList || $locked->status !== MemberListStatus::Ready) {
                throw new LogicException('Only a ready list can be used.');
            }

            $now = CarbonImmutable::now();
            $old = $lists->first(fn (MemberList $other): bool => $other->status === MemberListStatus::Active);

            if ($old instanceof MemberList) {
                self::purge($old, $now);
                $old->forceFill(['status' => MemberListStatus::Replaced])->save();
            }

            $locked->forceFill(['status' => MemberListStatus::Active, 'effective_at' => $now])->save();
            $list->setRawAttributes($locked->getAttributes(), true);

            $this->audit->by($actor)->record(MembersAuditAction::LIST_ACTIVATED, $locked, meta: [
                'list' => $locked->ulid,
                'rows' => $locked->valid_count,
                'old' => $old?->ulid,
            ]);

            RematchAfterListChange::dispatch($locked->id)->afterCommit();
        });
    }

    /**
     * Deletes a list's rows in chunks and makes its file expire now (unless it already expires sooner).
     */
    public static function purge(MemberList $list, CarbonImmutable $now): void
    {
        $list->rows()->select('id')->chunkById(self::DELETE_CHUNK, function ($rows) use ($list): void {
            $list->rows()->whereKey($rows->modelKeys())->delete();
        });

        $media = $list->loadMissing('media')->media;
        if ($media instanceof Media) {
            $media->expireAt($now);
        }
    }
}
