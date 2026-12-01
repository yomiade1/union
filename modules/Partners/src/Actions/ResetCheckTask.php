<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checks\CheckTasks;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\PartnerRequirement;

/**
 * Staff let a partner run a NIN check again (M4 close review): one answered
 * check per task otherwise, and the owner's name stays fixed while one is
 * linked. Staff with partners.partners.manage; the task is unlinked from its
 * check (the check row stays), its note cleared and, unless waived, set back
 * to missing. Audit partners.requirement.reset (partner, requirement).
 */
final readonly class ResetCheckTask
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private SetRequirementStatus $status,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidArgumentException when the task holds no answered NIN check
     */
    public function handle(User $staff, PartnerRequirement $row): void
    {
        if ($staff->type !== UserType::Staff || ! $staff->can(RunCheck::STAFF_PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if (! CheckTasks::ninAnswered($row)) {
            throw new InvalidArgumentException('The task holds no answered NIN check.');
        }
        $partner = CheckTasks::partnerOf($row);

        $this->db->transaction(function () use ($staff, $row, $partner): void {
            $row->forceFill(['check_id' => null, 'note' => null])->save();
            if ($row->status !== RequirementStatus::Waived && $row->status !== RequirementStatus::Missing) {
                $this->status->handle($row, RequirementStatus::Missing, $staff);
            }
            $this->audit->by($staff)->record(PartnersAuditAction::REQUIREMENT_RESET, $partner, meta: [
                'partner' => $partner->ulid,
                'requirement' => $row->requirement_key,
            ]);
        });
    }
}
