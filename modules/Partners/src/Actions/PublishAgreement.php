<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Agreements\Agreements;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Jobs\NotifyAgreementUpdate;
use Modules\Partners\Jobs\ResyncAgreementTasks;
use Modules\Partners\Models\Agreement;

/**
 * Publishes a draft agreement version and freezes it for good (S4.22,
 * PARTNERS §5 Stage 4, ADR-042): platform partners.agreements.manage. When
 * anyone signed an earlier version of the type, the version must start at
 * least partners.agreements.notice_days days from today (Lagos dates) and
 * its owners are told after commit (NotifyAgreementUpdate); otherwise it may
 * start any time from now. A type with a published version needs an English
 * "what changed". Audit partners.agreement.published (agreement, version).
 * After commit, ResyncAgreementTasks brings signers' agreement tasks up to
 * date (the note asking for the new signature, S4.23).
 */
final readonly class PublishAgreement
{
    public const string TIMEZONE = 'Africa/Lagos';

    public function __construct(private ConnectionInterface $db, private Audit $audit, private Agreements $agreements) {}

    /**
     * @throws AuthorizationException
     * @throws LogicException when the version is already published
     * @throws ValidationException effective_at or changes.en
     */
    public function handle(User $actor, Agreement $agreement): Agreement
    {
        SaveAgreementDraft::authorise($actor);

        $published = $this->db->transaction(function () use ($actor, $agreement): Agreement {
            $locked = Agreement::query()->lockForUpdate()->findOrFail($agreement->id);
            if ($locked->isPublished()) {
                throw new LogicException('The agreement version is already published.');
            }

            if (($locked->changes['en'] ?? '') === '' && SaveAgreementDraft::hasPublished($locked, $locked)) {
                throw ValidationException::withMessages(['changes.en' => __('partners.agreements.errors.changes')]);
            }

            $now = CarbonImmutable::now();
            if ($this->agreements->signedEarlier($locked->type, $locked)) {
                $days = self::noticeDays();
                $earliest = $now->setTimezone(self::TIMEZONE)->startOfDay()->addDays($days);
                if ($locked->effective_at->setTimezone(self::TIMEZONE)->startOfDay()->lessThan($earliest)) {
                    throw ValidationException::withMessages(['effective_at' => __('partners.agreements.errors.notice', ['days' => $days])]);
                }
            } elseif ($locked->effective_at->lessThan($now->startOfMinute())) {
                throw ValidationException::withMessages(['effective_at' => __('partners.agreements.errors.past')]);
            }

            $locked->forceFill(['published_at' => $now, 'published_by' => $actor->id])->save();

            $this->audit->by($actor)->record(PartnersAuditAction::AGREEMENT_PUBLISHED, $locked, meta: [
                'agreement' => $locked->ulid,
                'version' => $locked->version,
            ]);

            NotifyAgreementUpdate::dispatch($locked->id)->afterCommit();
            ResyncAgreementTasks::dispatch($locked->type->value)->afterCommit();

            return $locked;
        });

        return $agreement->setRawAttributes($published->getAttributes(), true);
    }

    public static function noticeDays(): int
    {
        $days = setting('partners.agreements.notice_days');

        return is_int($days) && $days >= 0 ? $days : 30;
    }
}
