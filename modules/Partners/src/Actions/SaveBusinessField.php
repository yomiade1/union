<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Changes\ChangeRules;
use Modules\Partners\Checks\CheckTasks;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Policies\PartnerPolicy;
use Modules\Partners\Support\DuplicateFinder;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\RestrictedCategories;

/**
 * Saves one business field from a field task (S4.11, PTR-01): someone holding
 * partners.business.manage, while the partner is editable; or platform staff
 * with partners.partners.manage while a partner our team set up is still a
 * draft (S4.24: the task then shows "Our team filled this in"). An empty value
 * clears the field (the trading name cannot be cleared). Audits the field name,
 * never the value, then refreshes the partner's field tasks and closes the change
 * requests the save answers (S5.06). A live partner may save too: a field
 * partners.changes.review_fields names opens a change request instead (S5.07). The CAC number and
 * tax number are saved by their own check tasks (S4.16), not here.
 */
final readonly class SaveBusinessField
{
    public const string PERMISSION = 'partners.business.manage';

    /** Values of partners.owner_role (a check constraint holds the same list). */
    public const array OWNER_ROLES = ['owner', 'director', 'partner', 'manager'];

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private RefreshFieldRequirements $refresh,
        private DuplicateFinder $duplicates,
        private FlagPartner $flag,
        private ResolveReviewRequests $resolve,
        private OpenChangeRequest $changes,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, Partner $partner, PartnerField $field, ?string $value): void
    {
        if (! PartnerAccess::allows($actor, self::PERMISSION, $partner) && ! self::staffMay($actor, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if (! $partner->isEditable() && ! $partner->isLive()) {
            throw new LogicException('The partner cannot change its details now.');
        }
        if (! self::editable($field)) {
            throw new InvalidArgumentException("The field [{$field->value}] is saved by its own task.");
        }

        if ($field === PartnerField::OwnerName && CheckTasks::ninLocks($partner)) {
            throw ValidationException::withMessages([$field->value => __('partners.task.errors.owner_name_locked')]);
        }

        $value = self::clean($value);
        $validator = Validator::make([$field->value => $value], [$field->value => self::rules($field)]);
        if ($validator->fails()) {
            throw ValidationException::withMessages([$field->value => __('partners.task.errors.'.$field->value)]);
        }

        // A live partner's change to a field the change rules name waits for staff (S5.07, ADR-047).
        if (ChangeRules::needsReview($partner, ChangeRules::nameOf($field))) {
            $this->changes->handle($actor, $partner, [ChangeRules::nameOf($field) => $value]);

            return;
        }

        $this->db->transaction(function () use ($actor, $partner, $field, $value): void {
            if ($partner->getAttribute($field->value) !== $value) {
                $partner->forceFill([$field->value => $value])->save();
                $this->audit->by($actor)->record(PartnersAuditAction::PARTNER_UPDATED, $partner, after: [
                    'fields' => [$field->value],
                ], meta: [
                    'partner' => $partner->ulid,
                ]);
            }

            $this->refresh->handle($partner, $actor);
            $this->resolve->handle($partner);
        });

        if (in_array($field, [PartnerField::TradingName, PartnerField::LegalName], true) && $value !== null) {
            $this->recheckName($partner, $value);
        }
    }

    /**
     * A new trading or legal name gets the apply form's checks again (M4 close review): close names in the same state
     * flag duplicate_name, restricted words flag restricted_words. Flags never block.
     */
    public function recheckName(Partner $partner, string $name): void
    {
        $matches = $this->duplicates->matchName($name, (string) $partner->state, $partner);
        if ($matches->isNotEmpty()) {
            $this->flag->handle($partner, PartnerFlag::DuplicateName, [
                'partners' => $matches->pluck('ulid')->values()->all(),
                'score' => (float) $matches->max(DuplicateFinder::SCORE),
            ]);
        }
        if (RestrictedCategories::flagsName($name)) {
            $this->flag->handle($partner, PartnerFlag::RestrictedWords);
        }
    }

    /**
     * Staff with partners.partners.manage, for an assisted partner still in draft (S4.24).
     */
    public static function staffMay(User $actor, Partner $partner): bool
    {
        return $actor->type === UserType::Staff && $partner->assisted && $partner->status === PartnerStatus::Draft
            && $actor->can(PartnerPolicy::MANAGE);
    }

    /**
     * Whether a field task may change this field (the CAC and tax numbers have their own tasks).
     */
    public static function editable(PartnerField $field): bool
    {
        return ! in_array($field, [PartnerField::CacNo, PartnerField::Tin], true);
    }

    /**
     * The value trimmed, with an empty string as null.
     */
    public static function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @return list<mixed>
     */
    public static function rules(PartnerField $field): array
    {
        return match ($field) {
            PartnerField::LegalName => ['nullable', 'string', 'min:2', 'max:200'],
            PartnerField::TradingName => ['required', 'string', 'min:2', 'max:150'],
            PartnerField::Website => ['nullable', 'string', 'max:255', 'url:https'],
            PartnerField::OwnerName => ['nullable', 'string', 'min:2', 'max:150'],
            PartnerField::OwnerRole => ['nullable', Rule::in(self::OWNER_ROLES)],
            PartnerField::CacNo, PartnerField::Tin => ['prohibited'],
        };
    }
}
