<?php

declare(strict_types=1);

namespace Modules\Members\Matching;

use Modules\Members\Enums\MatchOutcome;
use Modules\Members\Enums\MatchReason;
use Modules\Members\Support\PersonName;
use Modules\Orgs\Enums\OrganisationType;

/**
 * Decides what happens to a staff number and names a person sent (MEM-03,
 * ADR-031), from the active lists of their organisation and the levels above
 * it, nearest first. Writes nothing. The steps run in this order:
 *
 *  1. staff number used by another member of the union: review
 *  2. no active list: review
 *  3. not on any list: the not-on-list rule
 *  4. surname (exact, or close when the union allows it): the mismatch rule
 *  5. first name, when chosen: the mismatch rule
 *  6. branch, when chosen: review
 *  7. retired on the list: approve as retired while retired members keep access
 *  8. otherwise matched: approve when auto-approve is on
 *
 * Auto-approve "never" turns every approve into review.
 */
final readonly class MemberMatcher
{
    public function __construct(private MatchSource $source) {}

    public function match(MatchInput $input, MatchRules $rules): MatchResult
    {
        if ($this->source->staffNoInUse($input->union->id, $input->staffNoHash, $input->memberId)) {
            return new MatchResult(MatchOutcome::Review, MatchReason::StaffNoInUse);
        }

        $chain = $input->chain();
        $found = $this->source->activeRows($chain, $input->staffNoHash);
        if ($found['lists'] === []) {
            return new MatchResult(MatchOutcome::Review, MatchReason::NoList);
        }

        $row = null;
        foreach ($chain as $organisationId) {
            if (isset($found['rows'][$organisationId])) {
                $row = $found['rows'][$organisationId];
                break;
            }
        }
        if ($row === null) {
            return new MatchResult($rules->notOnList, MatchReason::NotOnList);
        }

        $reason = MatchReason::Matched;
        if (! PersonName::matches($row->surname_norm, $input->surname, close: false)) {
            if (! PersonName::matches($row->surname_norm, $input->surname, close: true)) {
                return new MatchResult($rules->onMismatch, MatchReason::SurnameMismatch, $row);
            }
            if (! $rules->closeSurname) {
                return new MatchResult(MatchOutcome::Review, MatchReason::SurnameClose, $row);
            }
            $reason = MatchReason::SurnameClose;
        }

        if ($rules->uses(MatchRules::FIELD_FIRST_NAME) && $row->first_name_norm !== null
            && $input->firstName !== null && PersonName::normalise($input->firstName) !== ''
            && ! PersonName::matches($row->first_name_norm, $input->firstName, close: $rules->closeSurname)) {
            return new MatchResult($rules->onMismatch, MatchReason::FirstNameMismatch, $row);
        }

        if ($rules->uses(MatchRules::FIELD_BRANCH) && $row->branch_ref !== null && $this->branchDiffers($row->branch_ref, $input)) {
            return new MatchResult(MatchOutcome::Review, MatchReason::BranchMismatch, $row);
        }

        if ($row->retired) {
            return $rules->retiredAccess && $rules->autoApprove
                ? new MatchResult(MatchOutcome::Approve, MatchReason::RetiredOnList, $row, asRetired: true)
                : new MatchResult(MatchOutcome::Review, MatchReason::RetiredOnList, $row);
        }

        return new MatchResult($rules->autoApprove ? MatchOutcome::Approve : MatchOutcome::Review, $reason, $row);
    }

    /**
     * A member who joined the union itself (no branch) has no branch to compare.
     */
    private function branchDiffers(string $branchRef, MatchInput $input): bool
    {
        $organisation = $input->organisation;
        if ($organisation->type === OrganisationType::Union) {
            return false;
        }

        $names = array_filter([PersonName::normalise($organisation->name), PersonName::normalise((string) $organisation->short_name)]);

        return ! in_array($branchRef, $names, true);
    }
}
