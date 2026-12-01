<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Staff waive a task a partner does not need (S4.24, PARTNERS §14): platform
 * partners.requirements.waive, a requirement marked waivable, and a note of 5
 * to 500 characters the partner sees ("Not needed: :note"). The task is
 * waived by the staff member (SetRequirementStatus). Audit
 * partners.requirement.waived (partner, requirement; never the note).
 */
final readonly class WaiveRequirement
{
    public const string PERMISSION = 'partners.requirements.waive';

    public const int NOTE_MIN = 5;

    public const int NOTE_MAX = 500;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private SetRequirementStatus $status,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException requirement (not waivable) or note
     */
    public function handle(User $staff, PartnerRequirement $row, string $note): void
    {
        if ($staff->type !== UserType::Staff || ! $staff->can(self::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        $partner = Partner::query()->withoutGlobalScope(PartnerScope::class)->findOrFail($row->partner_id);
        if (! $row->applies || ! (self::requirement($partner, $row)->waivable ?? false)) {
            throw ValidationException::withMessages(['requirement' => __('partners.waive.errors.not_waivable')]);
        }
        $note = trim((string) preg_replace('/\s+/u', ' ', $note));
        if (mb_strlen($note) < self::NOTE_MIN || mb_strlen($note) > self::NOTE_MAX) {
            throw ValidationException::withMessages(['note' => __('partners.waive.errors.note')]);
        }

        $this->db->transaction(function () use ($staff, $row, $note, $partner): void {
            $this->status->handle($row, RequirementStatus::Waived, $staff, $note);
            $this->audit->by($staff)->record(PartnersAuditAction::REQUIREMENT_WAIVED, $partner, meta: [
                'partner' => $partner->ulid,
                'requirement' => $row->requirement_key,
            ]);
        });
    }

    /**
     * Whether staff may waive the task now (it can be waived and is not already).
     */
    public static function waivable(Partner $partner, PartnerRequirement $row): bool
    {
        return $row->applies && $row->status !== RequirementStatus::Waived && (self::requirement($partner, $row)->waivable ?? false);
    }

    private static function requirement(Partner $partner, PartnerRequirement $row): ?ResolvedRequirement
    {
        foreach (app(RequirementResolver::class)->for($partner) as $requirement) {
            if ($requirement->key === $row->requirement_key) {
                return $requirement;
            }
        }

        return null;
    }
}
