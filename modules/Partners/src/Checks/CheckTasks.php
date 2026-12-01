<?php

declare(strict_types=1);

namespace Modules\Partners\Checks;

use InvalidArgumentException;
use LogicException;
use Modules\Partners\Actions\SetRequirementStatus;
use Modules\Partners\Actions\SwitchToUpload;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerCheck;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Scopes\PartnerScope;

/**
 * What the check task actions share (S4.16): finding a partner's check tasks
 * of a type, and recording a lookup's outcome on a task row.
 */
final readonly class CheckTasks
{
    public function __construct(
        private RequirementResolver $resolver,
        private SetRequirementStatus $status,
        private SwitchToUpload $switch,
    ) {}

    /**
     * The applying check tasks of the type, with their requirements.
     *
     * @return list<array{requirement: ResolvedRequirement, row: PartnerRequirement}>
     */
    public function of(Partner $partner, CheckType $type): array
    {
        $requirements = array_values(array_filter(
            $this->resolver->for($partner),
            fn (ResolvedRequirement $r): bool => $r->type === RequirementType::Check && ($r->rules['check'] ?? null) === $type->value,
        ));
        if ($requirements === []) {
            return [];
        }

        $rows = PartnerRequirement::query()->where('partner_id', $partner->id)->where('applies', true)
            ->whereIn('requirement_key', array_map(fn (ResolvedRequirement $r): string => $r->key, $requirements))
            ->get()->keyBy('requirement_key');

        $tasks = [];
        foreach ($requirements as $requirement) {
            $row = $rows->get($requirement->key);
            if ($row instanceof PartnerRequirement) {
                $tasks[] = ['requirement' => $requirement, 'row' => $row];
            }
        }

        return $tasks;
    }

    /**
     * The requirement behind a check task row of the type, or InvalidArgumentException.
     */
    public function requirementFor(PartnerRequirement $row, CheckType $type): ResolvedRequirement
    {
        foreach ($this->of(self::partnerOf($row), $type) as $task) {
            if ($task['row']->id === $row->id) {
                return $task['requirement'];
            }
        }

        throw new InvalidArgumentException("The task [{$row->requirement_key}] is not a {$type->value} check.");
    }

    /**
     * Links a check to the task and records what the lookup means for it: found clears a fallback and sends the
     * task back to do until the partner confirms (CAC) or is scored (tax number); not found leaves it to do with
     * the note; unavailable switches the task to an upload. A waived task keeps its status.
     */
    public function record(PartnerRequirement $row, PartnerCheck $check, string $shownNumber): void
    {
        $row->forceFill(['check_id' => $check->id]);

        match ($check->status) {
            CheckStatus::Found => $row->forceFill(['fallback' => false, 'note' => null]),
            CheckStatus::NotFound => $row->forceFill(['note' => (string) __('partners.checks.not_found', ['number' => $shownNumber])]),
            CheckStatus::Unavailable => null,
        };
        $row->save();

        if ($check->status === CheckStatus::Unavailable) {
            $this->switch->handle($row, (string) $check->error);

            return;
        }
        if ($row->status !== RequirementStatus::Waived && $row->status !== RequirementStatus::Missing) {
            $this->status->handle($row, RequirementStatus::Missing);
        }
    }

    /**
     * Whether a NIN check the provider answered (found or not found) is linked to the task: one per task until staff
     * reset it (M4 close review), so a task cannot be used to look up other people's numbers.
     */
    public static function ninAnswered(PartnerRequirement $row): bool
    {
        return $row->check_id !== null && PartnerCheck::query()->withoutGlobalScope(PartnerScope::class)
            ->whereKey($row->check_id)->where('type', CheckType::Nin)
            ->whereIn('status', [CheckStatus::Found, CheckStatus::NotFound])->exists();
    }

    /**
     * Whether any task of the partner holds an answered NIN check: the owner's name is then fixed until staff reset it.
     */
    public static function ninLocks(Partner $partner): bool
    {
        return PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $partner->id)->where('applies', true)
            ->whereIn('check_id', PartnerCheck::query()->withoutGlobalScope(PartnerScope::class)->select('id')
                ->where('partner_id', $partner->id)->where('type', CheckType::Nin)
                ->whereIn('status', [CheckStatus::Found, CheckStatus::NotFound]))
            ->exists();
    }

    public static function partnerOf(PartnerRequirement $row): Partner
    {
        return Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($row->partner_id);
    }

    /**
     * @throws LogicException
     */
    public static function ensureEditable(Partner $partner): void
    {
        if (! $partner->isEditable()) {
            throw new LogicException('The partner cannot change its details now.');
        }
    }
}
