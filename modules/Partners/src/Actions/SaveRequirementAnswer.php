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
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;

/**
 * Saves the answer to a question task (S4.11): a written answer up to the
 * question's `max` (default 1,000), `yes` or `no`, or one of the options. The
 * answer is kept encrypted in `value` and the task is sent. An empty written
 * answer puts the task back to do. Audited without the answer.
 */
final readonly class SaveRequirementAnswer
{
    public const int DEFAULT_MAX = 1000;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private SetRequirementStatus $status,
        private RequirementResolver $resolver,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, PartnerRequirement $row, string $answer): void
    {
        $partner = self::partnerFor($actor, $row);
        $requirement = self::requirement($this->resolver, $partner, $row, RequirementType::Question);

        $answer = trim($answer);
        $kind = $requirement->rules['kind'] ?? 'text';
        if ($kind === 'text') {
            $max = self::max($requirement);
            if (mb_strlen($answer) > $max) {
                throw ValidationException::withMessages(['answer' => __('partners.task.errors.answer', ['max' => $max])]);
            }
        } elseif (! in_array($answer, self::choices($requirement), true)) {
            throw ValidationException::withMessages(['answer' => __('partners.task.errors.choice')]);
        }

        $this->db->transaction(function () use ($actor, $partner, $row, $answer): void {
            $row->forceFill(['value' => $answer === '' ? null : ['answer' => $answer]]);
            $this->status->handle($row, $answer === '' ? RequirementStatus::Missing : RequirementStatus::Submitted, $actor);

            $this->audit->by($actor)->record(PartnersAuditAction::REQUIREMENT_ANSWERED, $partner, meta: [
                'partner' => $partner->ulid,
                'requirement' => $row->requirement_key,
            ]);
        });
    }

    /**
     * The longest written answer allowed.
     */
    public static function max(ResolvedRequirement $requirement): int
    {
        $max = $requirement->rules['max'] ?? null;

        return is_int($max) ? $max : self::DEFAULT_MAX;
    }

    /**
     * The answers a yes or no question or a list question takes.
     *
     * @return list<string>
     */
    public static function choices(ResolvedRequirement $requirement): array
    {
        if (($requirement->rules['kind'] ?? null) === 'yes_no') {
            return ['yes', 'no'];
        }
        $options = $requirement->rules['options'] ?? [];

        return is_array($options) ? array_values(array_map('strval', $options)) : [];
    }

    /**
     * The row's partner, once the actor may change it and it is editable.
     *
     * @throws AuthorizationException
     */
    public static function partnerFor(User $actor, PartnerRequirement $row): Partner
    {
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($row->partner_id);
        if (! PartnerAccess::allows($actor, SaveBusinessField::PERMISSION, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if (! $partner->isEditable()) {
            throw new LogicException('The partner cannot change its details now.');
        }

        return $partner;
    }

    /**
     * The resolved requirement behind an applying row, of the type expected.
     */
    public static function requirement(RequirementResolver $resolver, Partner $partner, PartnerRequirement $row, RequirementType $type): ResolvedRequirement
    {
        foreach ($resolver->for($partner) as $requirement) {
            if ($requirement->key === $row->requirement_key && $row->applies && $requirement->type === $type) {
                return $requirement;
            }
        }

        throw new InvalidArgumentException("The task [{$row->requirement_key}] is not a {$type->value} task of this partner.");
    }
}
