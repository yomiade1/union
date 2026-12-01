<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Identity\Models\User;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Checks\CheckStatus;
use Modules\Partners\Checks\CheckTasks;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\PartnerCheck;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Support\PartnerAccess;

/**
 * Checks a director's NIN for a NIN check task, where a requirement set asks
 * for one (S4.16): someone with partners.business.manage, while the partner is
 * editable. The number is never stored (RunCheck keeps a keyed hash and only
 * that it was found). A name score at or above partners.checks.name_pass
 * passes (when the requirement auto-passes, else it is sent); a lower score is
 * sent for review with `name_mismatch`. Not found or unavailable: as LookUpCac.
 * One answered check per task (M4 close review): another needs staff to reset
 * the task (ResetCheckTask); an unavailable answer does not count.
 */
final readonly class CheckIdentityNumber
{
    public function __construct(
        private RunCheck $run,
        private CheckTasks $tasks,
        private SetRequirementStatus $status,
        private FlagPartner $flag,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidArgumentException when the row is not a NIN check task
     * @throws LogicException when the partner cannot change its details now
     * @throws ValidationException `nin`
     */
    public function handle(User $actor, PartnerRequirement $row, string $nin): PartnerCheck
    {
        $partner = CheckTasks::partnerOf($row);
        if (! PartnerAccess::allows($actor, SaveBusinessField::PERMISSION, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        CheckTasks::ensureEditable($partner);
        $requirement = $this->tasks->requirementFor($row, CheckType::Nin);
        if (CheckTasks::ninAnswered($row)) {
            throw ValidationException::withMessages(['nin' => __('partners.nin.errors.used')]);
        }
        $digits = (string) preg_replace('/\s+/', '', $nin);
        if (preg_match('/^\d{11}$/', $digits) !== 1) {
            throw ValidationException::withMessages(['nin' => __('partners.nin.errors.number')]);
        }

        $check = $this->run->handle($actor, $partner, CheckType::Nin, new CheckInput($digits, name: $partner->owner_name));
        $this->tasks->record($row, $check, substr($digits, 0, 2).'•••'.substr($digits, -2));

        if ($check->status === CheckStatus::Found && $row->status !== RequirementStatus::Waived) {
            [$pass] = CheckTaxNumber::thresholds();
            $score = $check->name_score ?? 0;
            if ($score >= $pass) {
                $this->status->handle($row, $requirement->autoPass ? RequirementStatus::Passed : RequirementStatus::Submitted, $actor);
            } else {
                $this->status->handle($row, RequirementStatus::Submitted, $actor);
                $this->flag->handle($partner, PartnerFlag::NameMismatch, ['check' => $check->ulid, 'score' => $score]);
            }
        }

        return $check;
    }
}
