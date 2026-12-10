<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Core\Taxonomy\Terms;
use Modules\Identity\Models\User;
use Modules\Orgs\Support\NigerianStates;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\ChangeRequestStatus;
use Modules\Partners\Enums\LocationStatus;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Models\ChangeRequest;
use Modules\Partners\Models\Partner;
use Modules\Partners\Notifications\ChangeRequestDecided;
use Modules\Partners\Support\DuplicateFinder;
use Modules\Partners\Support\PartnerOwners;
use Modules\Partners\Support\TaxNumber;

/**
 * Staff approve or decline a change request (S5.07, PARTNERS §11, ADR-047):
 * partners.changes.review, pending only. Approving writes the fields (only this
 * action writes them for staff), then runs the checks a direct save runs: a new
 * trading or legal name is matched against other partners and the restricted
 * words, a new CAC number against other partners (duplicate_cac). A location
 * in a new state opens. Declining needs a note of 5 to 500 characters (written
 * for the partner, never audited); a declined location closes. Audit
 * partners.change_request.decided with field names and the decision;
 * ChangeRequestDecided to the people who manage the business.
 */
final readonly class DecideChangeRequest
{
    public const string PERMISSION = 'partners.changes.review';

    public const int NOTE_MIN = 5;

    public const int NOTE_MAX = 500;

    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private Terms $terms,
        private SaveBusinessField $fields,
        private DuplicateFinder $duplicates,
        private FlagPartner $flag,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException note, or request when it is no longer pending
     */
    public function handle(User $staff, ChangeRequest $request, bool $approve, ?string $note = null): void
    {
        if (! $staff->can(self::PERMISSION)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        $note = SaveBusinessField::clean($note);
        if (! $approve && ($note === null || mb_strlen($note) < self::NOTE_MIN || mb_strlen($note) > self::NOTE_MAX)) {
            throw ValidationException::withMessages(['note' => __('partners.changes.errors.note', ['min' => self::NOTE_MIN, 'max' => self::NOTE_MAX])]);
        }

        $partner = $this->db->transaction(function () use ($staff, $request, $approve, $note): Partner {
            $locked = ChangeRequest::query()->withoutGlobalScopes()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ChangeRequestStatus::Pending) {
                throw ValidationException::withMessages(['request' => __('partners.changes.errors.not_pending')]);
            }
            $partner = Partner::query()->withoutGlobalScopes()->whereKey($locked->partner_id)->lockForUpdate()->firstOrFail();

            $location = $locked->location();
            if ($location !== null) {
                $location->forceFill(['status' => $approve ? LocationStatus::Active : LocationStatus::Closed])->save();
            } elseif ($approve) {
                $this->apply($partner, $locked->fields);
            }

            $locked->forceFill([
                'status' => $approve ? ChangeRequestStatus::Approved : ChangeRequestStatus::Declined,
                'reviewer_id' => $staff->id,
                'decided_at' => now(),
                'note' => $approve ? null : $note,
            ])->save();

            $this->audit->by($staff)->record(PartnersAuditAction::CHANGE_REQUEST_DECIDED, $locked, after: [
                'status' => $locked->status->value,
            ], meta: [
                'partner' => $partner->ulid,
                'fields' => array_keys($locked->fields),
                'decision' => $approve ? 'approved' : 'declined',
                'note_set' => ! $approve,
            ]);

            return $partner;
        });

        $request->refresh();
        if ($approve && $request->location() === null) {
            $this->recheck($partner, $request->fields);
        }

        $people = PartnerOwners::withPermission($partner, SaveBusinessField::PERMISSION);
        if ($people !== []) {
            Notification::send($people, new ChangeRequestDecided($partner->ulid, $partner->trading_name, $approve, self::labels($request), $approve ? null : $note));
        }
    }

    /**
     * What a request changes, by label: field names, or "New location in Kano".
     *
     * @return list<string>
     */
    public static function labels(ChangeRequest $request): array
    {
        if ($request->isLocation()) {
            return [__('partners.changes.new_location', ['state' => NigerianStates::name((string) ($request->fields['state']['after'] ?? ''))])];
        }

        return array_map(fn (string $name): string => __('partners.changes.fields.'.$name), array_keys($request->fields));
    }

    /**
     * @param  array<string, array{before: string|null, after: string|null}>  $fields
     */
    private function apply(Partner $partner, array $fields): void
    {
        foreach ($fields as $name => $item) {
            $after = $item['after'];
            $values = match ($name) {
                'cac' => ['cac_no' => $after, 'cac_type' => $after === null ? null : OpenChangeRequest::cacType($after)],
                'tax_number' => ['tin' => $after, 'tin_hash' => $after === null ? null : TaxNumber::hash($after)],
                'type' => ['type_term_id' => $this->terms->findOrFail('partner_type', (string) $after)->id],
                'category' => ['category_term_id' => $this->terms->findOrFail('partner_category', (string) $after)->id],
                default => [$name => $after],
            };
            $partner->forceFill($values);
        }
        $partner->save();
    }

    /**
     * The checks a direct save runs, after the transaction (flags never block).
     *
     * @param  array<string, array{before: string|null, after: string|null}>  $fields
     */
    private function recheck(Partner $partner, array $fields): void
    {
        foreach (['trading_name', 'legal_name'] as $name) {
            $value = $fields[$name]['after'] ?? null;
            if ($value !== null) {
                $this->fields->recheckName($partner, $value);
            }
        }
        $cac = $fields['cac']['after'] ?? null;
        if ($cac !== null) {
            $others = $this->duplicates->findByCac($cac, $partner);
            if ($others->isNotEmpty()) {
                $this->flag->handle($partner, PartnerFlag::DuplicateCac, ['partners' => $others->pluck('ulid')->all()]);
            }
        }
    }
}
