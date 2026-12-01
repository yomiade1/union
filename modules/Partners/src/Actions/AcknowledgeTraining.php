<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Requirements\RequirementResolver;

/**
 * "I have read this" on a training task (S4.11; quizzes arrive with the help
 * centre in M9): the task passes. Ticking it again changes nothing.
 */
final readonly class AcknowledgeTraining
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private SetRequirementStatus $status,
        private RequirementResolver $resolver,
    ) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, PartnerRequirement $row): void
    {
        $partner = SaveRequirementAnswer::partnerFor($actor, $row);
        SaveRequirementAnswer::requirement($this->resolver, $partner, $row, RequirementType::Training);
        if ($row->status === RequirementStatus::Passed) {
            return;
        }

        $this->db->transaction(function () use ($actor, $partner, $row): void {
            $this->status->handle($row, RequirementStatus::Passed, $actor);
            $this->audit->by($actor)->record(PartnersAuditAction::REQUIREMENT_ACKNOWLEDGED, $partner, meta: [
                'partner' => $partner->ulid,
                'requirement' => $row->requirement_key,
            ]);
        });
    }
}
