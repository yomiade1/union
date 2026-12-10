<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Core\Taxonomy\Terms;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Changes\ChangeRules;
use Modules\Partners\Enums\CacType;
use Modules\Partners\Enums\ChangeRequestStatus;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Models\ChangeRequest;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\CacNumber;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\TaxNumber;

/**
 * Opens a change request for a live partner (S5.07, PARTNERS §11, ADR-047):
 * business fields (ChangeRules::FIELDS) asked by someone holding
 * partners.business.manage, or a location in a new state (called by
 * SaveLocation). Values are checked as a direct save would check them. One
 * pending request per subject: a new change is merged into the pending one
 * (the first `before` is kept); a field changed back to its current value
 * drops out, and a request left with nothing is withdrawn. Audit
 * partners.change_request.opened with field names, never values.
 */
final readonly class OpenChangeRequest
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private Terms $terms,
    ) {}

    /**
     * @param  array<string, string|null>  $changes  ChangeRules::FIELDS name => the new value
     *
     * @throws AuthorizationException
     * @throws ValidationException keyed by field name
     */
    public function handle(User $actor, Partner $partner, array $changes): ?ChangeRequest
    {
        if (! PartnerAccess::allows($actor, SaveBusinessField::PERMISSION, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if (! $partner->isLive()) {
            throw new LogicException('Only a live partner asks for a change.');
        }

        $fields = [];
        foreach ($changes as $name => $value) {
            if (! in_array($name, ChangeRules::FIELDS, true)) {
                throw new InvalidArgumentException("Unknown change field [{$name}].");
            }
            $fields[$name] = ['before' => $this->current($partner, $name), 'after' => $this->checked($name, $value)];
        }

        return $this->db->transaction(fn (): ?ChangeRequest => $this->write($actor, $partner, $partner, $fields));
    }

    /**
     * A location of a live partner in a state where it has no open location (SaveLocation, in its transaction).
     */
    public function forLocation(User $actor, Partner $partner, PartnerLocation $location): ChangeRequest
    {
        $request = $this->write($actor, $partner, $location, ['state' => ['before' => null, 'after' => $location->state]]);

        return $request ?? throw new LogicException('A location request always holds its state.');
    }

    /**
     * The value a field holds now, as a change request stores it.
     */
    public function current(Partner $partner, string $name): ?string
    {
        $value = match ($name) {
            'cac' => $partner->cac_no,
            'tax_number' => $partner->tin,
            'type' => $partner->type?->slug,
            'category' => $partner->category?->slug,
            default => $partner->getAttribute($name),
        };

        return is_string($value) ? $value : null;
    }

    /**
     * @param  array<string, array{before: string|null, after: string|null}>  $fields
     */
    private function write(User $actor, Partner $partner, Model $subject, array $fields): ?ChangeRequest
    {
        $pending = ChangeRequest::query()->withoutGlobalScope(PartnerScope::class)
            ->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())
            ->where('status', ChangeRequestStatus::Pending->value)->lockForUpdate()->first();

        $merged = $pending === null ? [] : $pending->fields;
        foreach ($fields as $name => $item) {
            $before = array_key_exists($name, $merged) ? $merged[$name]['before'] : $item['before'];
            if ($item['after'] === $before && ! $subject instanceof PartnerLocation) {
                unset($merged[$name]);

                continue;
            }
            $merged[$name] = ['before' => $before, 'after' => $item['after']];
        }

        if ($merged === []) {
            $pending?->forceFill(['status' => ChangeRequestStatus::Withdrawn, 'decided_at' => now()])->save();

            return null;
        }

        $request = $pending ?? new ChangeRequest;
        $request->forceFill([
            'partner_id' => $partner->id,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'fields' => $merged,
            'requested_by' => $actor->id,
        ])->save();

        $this->audit->by($actor)->record(PartnersAuditAction::CHANGE_REQUEST_OPENED, $request, meta: [
            'partner' => $partner->ulid,
            'fields' => array_keys($merged),
        ]);

        return $request;
    }

    /**
     * The new value, checked and normalised as a direct save would.
     *
     * @throws ValidationException
     */
    private function checked(string $name, ?string $value): ?string
    {
        $value = SaveBusinessField::clean($value);
        $fail = fn (): ValidationException => ValidationException::withMessages([$name => __('partners.changes.errors.'.$name)]);

        switch ($name) {
            case 'cac':
                $type = $this->cacType((string) $value);
                if ($type === null || ! CacNumber::valid((string) $value, $type)) {
                    throw $fail();
                }

                return CacNumber::normalise((string) $value, $type);
            case 'tax_number':
                if ($value === null || ! TaxNumber::valid($value)) {
                    throw $fail();
                }

                return TaxNumber::normalise($value);
            case 'type':
            case 'category':
                if ($value === null || $this->terms->find('partner_'.$name, $value) === null) {
                    throw $fail();
                }

                return $value;
            default:
                $field = PartnerField::from($name);
                if (Validator::make([$name => $value], [$name => SaveBusinessField::rules($field)])->fails()) {
                    throw ValidationException::withMessages([$name => __('partners.task.errors.'.$name)]);
                }

                return $value;
        }
    }

    /**
     * The registration type a CAC number names by its prefix (RC, BN or IT).
     */
    public static function cacType(string $value): ?CacType
    {
        $prefix = strtolower(substr(strtoupper(trim($value)), 0, 2));

        return CacType::tryFrom($prefix);
    }
}
