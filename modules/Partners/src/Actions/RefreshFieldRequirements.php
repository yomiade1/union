<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Modules\Identity\Models\User;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;

/**
 * Keeps a partner's field tasks in step with its columns (S4.11): a field task
 * whose required fields are all filled is sent (submitted); one with a required
 * field empty goes back to to do (missing). A task already passed or waived
 * stays as it is while complete; a failed task is sent again once complete.
 */
final readonly class RefreshFieldRequirements
{
    public function __construct(
        private RequirementResolver $resolver,
        private SetRequirementStatus $status,
    ) {}

    public function handle(Partner $partner, ?User $by = null): void
    {
        $requirements = array_filter($this->resolver->for($partner), fn (ResolvedRequirement $r): bool => $r->type === RequirementType::Field);
        if ($requirements === []) {
            return;
        }

        $rows = PartnerRequirement::query()
            ->where('partner_id', $partner->id)
            ->where('applies', true)
            ->whereIn('requirement_key', array_map(fn (ResolvedRequirement $r): string => $r->key, $requirements))
            ->get()
            ->keyBy('requirement_key');

        foreach ($requirements as $requirement) {
            $row = $rows->get($requirement->key);
            if ($row instanceof PartnerRequirement) {
                $this->refreshRow($partner, $requirement, $row, $by);
            }
        }
    }

    public function refreshRow(Partner $partner, ResolvedRequirement $requirement, PartnerRequirement $row, ?User $by = null): void
    {
        $complete = self::complete($partner, $requirement);
        $current = $row->status;

        $next = match (true) {
            $complete && in_array($current, [RequirementStatus::Missing, RequirementStatus::Failed, RequirementStatus::Expired], true) => RequirementStatus::Submitted,
            ! $complete && in_array($current, [RequirementStatus::Submitted, RequirementStatus::Passed], true) => RequirementStatus::Missing,
            default => null,
        };

        if ($next !== null) {
            $this->status->handle($row, $next, $by);
        }
    }

    /**
     * Whether every required field of a field requirement has a value on the partner.
     */
    public static function complete(Partner $partner, ResolvedRequirement $requirement): bool
    {
        $fields = is_array($requirement->rules['fields'] ?? null) ? $requirement->rules['fields'] : [];
        foreach ($fields as $field) {
            if (! is_array($field) || ($field['required'] ?? false) !== true) {
                continue;
            }
            $value = $partner->getAttribute((string) $field['field']);
            if ($value === null || (is_string($value) && trim($value) === '')) {
                return false;
            }
        }

        return true;
    }
}
