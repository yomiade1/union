<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Checks\CheckStatus;
use Modules\Partners\Checks\CheckTasks;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\PartnerCheck;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Settings\Rules\NameScoreOrder;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\TaxNumber;

/**
 * Checks a tax number for a partner's tax number task (S4.16, PTR-03):
 * someone with partners.business.manage, while the partner is editable and has
 * a legal name. The number is saved encrypted with its keyed hash, then
 * checked against the legal name (RunCheck scores the name). A score at or
 * above partners.checks.name_pass passes (when the requirement auto-passes,
 * else it is sent); from partners.checks.name_review it is sent and flagged
 * `name_mismatch`; below, the task fails with a note and the upload choice.
 * Not found or unavailable: as LookUpCac. The number is never audited or
 * logged (`tax_number_set` only).
 */
final readonly class CheckTaxNumber
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private RunCheck $run,
        private CheckTasks $tasks,
        private SetRequirementStatus $status,
        private FlagPartner $flag,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidArgumentException when the row is not a tax number check task
     * @throws LogicException when the partner cannot change its details now
     * @throws ValidationException `tin` (the number, or no legal name yet)
     */
    public function handle(User $actor, PartnerRequirement $row, string $tin): PartnerCheck
    {
        $partner = CheckTasks::partnerOf($row);
        if (! PartnerAccess::allows($actor, SaveBusinessField::PERMISSION, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        CheckTasks::ensureEditable($partner);
        $requirement = $this->tasks->requirementFor($row, CheckType::Tin);
        $legalName = $partner->legal_name;
        if ($legalName === null || trim($legalName) === '') {
            throw ValidationException::withMessages(['tin' => __('partners.tin.legal_name_first')]);
        }
        if (! TaxNumber::valid($tin)) {
            throw ValidationException::withMessages(['tin' => __('partners.tin.errors.number')]);
        }
        $digits = TaxNumber::normalise($tin);

        if ($partner->tin !== $digits) {
            $this->db->transaction(function () use ($actor, $partner, $digits): void {
                $partner->forceFill(['tin' => $digits, 'tin_hash' => TaxNumber::hash($digits)])->save();
                $this->audit->by($actor)->record(PartnersAuditAction::PARTNER_UPDATED, $partner, after: [
                    'tax_number_set' => true,
                ], meta: [
                    'partner' => $partner->ulid,
                ]);
            });
        }

        $check = $this->run->handle($actor, $partner, CheckType::Tin, new CheckInput($digits, name: $legalName));
        $this->tasks->record($row, $check, TaxNumber::mask($digits));

        if ($check->status === CheckStatus::Found && $row->status !== RequirementStatus::Waived) {
            $score = $check->name_score ?? 0;
            [$pass, $review] = self::thresholds();
            if ($score >= $pass) {
                $this->status->handle($row, $requirement->autoPass ? RequirementStatus::Passed : RequirementStatus::Submitted, $actor);
            } elseif ($score >= $review) {
                $this->status->handle($row, RequirementStatus::Submitted, $actor);
                $this->flag->handle($partner, PartnerFlag::NameMismatch, ['check' => $check->ulid, 'score' => $score]);
            } else {
                $this->status->handle($row, RequirementStatus::Failed, $actor, (string) __('partners.tin.mismatch'));
            }
        }

        return $check;
    }

    /**
     * The pass and review scores.
     *
     * @return array{0: int, 1: int}
     */
    public static function thresholds(): array
    {
        $pass = setting(NameScoreOrder::PASS);
        $review = setting(NameScoreOrder::REVIEW);

        return [is_int($pass) ? $pass : 85, is_int($review) ? $review : 60];
    }
}
