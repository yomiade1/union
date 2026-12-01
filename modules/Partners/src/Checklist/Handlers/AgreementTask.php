<?php

declare(strict_types=1);

namespace Modules\Partners\Checklist\Handlers;

use Carbon\CarbonImmutable;
use Modules\Partners\Actions\PublishAgreement;
use Modules\Partners\Actions\SetRequirementStatus;
use Modules\Partners\Agreements\Agreements;
use Modules\Partners\Checklist\TaskHandler;
use Modules\Partners\Enums\AgreementType;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Enums\RequirementType;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\AgreementPage;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Requirements\ResolvedRequirement;

/**
 * The "Partner agreement" task (S4.23, PTR-06, ADR-042): done on the Agreement
 * page. No URL while no partner agreement is in force (the task shows "Not
 * available yet" and does not block). Passed when the partner signed the
 * version in force, or a later one, or an earlier one when no version since
 * asked to be signed again (requires_resign). When a version in force asks for
 * a new signature the partner has not given, the task is back to do with its
 * start date as the due date; while such a version is still upcoming the task
 * keeps its status with the note "Sign the new version by :date.". Kept in
 * step by SignPartnerAgreement and ResyncAgreementTasks; a waived task is left
 * alone.
 */
final class AgreementTask implements TaskHandler
{
    public function url(Partner $partner, ResolvedRequirement $requirement): ?string
    {
        return app(Agreements::class)->current(self::typeOf($requirement)) === null
            ? null
            : AgreementPage::getUrl(panel: 'partner', tenant: $partner);
    }

    public function refresh(Partner $partner, PartnerRequirement $row): void
    {
        foreach (app(RequirementResolver::class)->for($partner) as $requirement) {
            if ($requirement->key === $row->requirement_key && $requirement->type === RequirementType::Agreement) {
                $this->apply($partner, $row, $requirement);
            }
        }
    }

    /**
     * Refreshes every applying agreement task of the partner.
     */
    public function refreshPartner(Partner $partner): void
    {
        $requirements = array_filter(app(RequirementResolver::class)->for($partner), fn (ResolvedRequirement $r): bool => $r->type === RequirementType::Agreement);
        if ($requirements === []) {
            return;
        }
        $rows = PartnerRequirement::query()->where('partner_id', $partner->id)->where('applies', true)
            ->whereIn('requirement_key', array_map(fn (ResolvedRequirement $r): string => $r->key, $requirements))
            ->get()->keyBy('requirement_key');

        foreach ($requirements as $requirement) {
            $row = $rows->get($requirement->key);
            if ($row instanceof PartnerRequirement) {
                $this->apply($partner, $row, $requirement);
            }
        }
    }

    /**
     * Whether the partner's signatures meet the versions in force, and when not, the start of the version that
     * asks for a new signature (null when the partner never signed one).
     *
     * @return array{met: bool, dueAt: CarbonImmutable|null}
     */
    public static function standing(Partner $partner, AgreementType $type): array
    {
        $versions = Agreement::query()->where('type', $type->value)->whereNotNull('published_at')
            ->where('effective_at', '<=', CarbonImmutable::now())
            ->orderByDesc('effective_at')->orderByDesc('id')
            ->get(['id', 'effective_at', 'requires_resign']);
        $signed = array_flip(self::signedIds($partner, $versions->modelKeys()));

        $needed = null;
        foreach ($versions as $version) {
            if (isset($signed[$version->id])) {
                return ['met' => true, 'dueAt' => null];
            }
            if ($version->requires_resign) {
                $needed = $version;
                break;
            }
        }

        return ['met' => false, 'dueAt' => $needed !== null && $signed !== [] ? $needed->effective_at : null];
    }

    public static function typeOf(ResolvedRequirement $requirement): AgreementType
    {
        $type = $requirement->rules['agreement_type'] ?? null;

        return (is_string($type) ? AgreementType::tryFrom($type) : null) ?? AgreementType::Partner;
    }

    private function apply(Partner $partner, PartnerRequirement $row, ResolvedRequirement $requirement): void
    {
        if ($row->status === RequirementStatus::Waived) {
            return;
        }

        $type = self::typeOf($requirement);
        ['met' => $met, 'dueAt' => $dueAt] = self::standing($partner, $type);

        $note = null;
        $upcoming = app(Agreements::class)->upcoming($type);
        if ($upcoming !== null && $upcoming->requires_resign && self::signedIds($partner, [$upcoming->id]) === []
            && ($met || $dueAt !== null)) {
            $note = __('partners.agreement.resign_note', ['date' => $upcoming->effective_at->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j F Y')]);
        } elseif ($dueAt !== null) {
            $note = __('partners.agreement.resign_note', ['date' => $dueAt->setTimezone(PublishAgreement::TIMEZONE)->translatedFormat('j F Y')]);
        }

        $row->forceFill(['note' => $note, 'due_at' => $dueAt]);
        $status = $met ? RequirementStatus::Passed : RequirementStatus::Missing;
        if ($row->status !== $status) {
            app(SetRequirementStatus::class)->handle($row, $status);
        } elseif ($row->isDirty()) {
            $row->save();
        }
    }

    /**
     * The ids among $agreementIds the partner signed.
     *
     * @param  list<int>|array<int, mixed>  $agreementIds
     * @return list<int>
     */
    private static function signedIds(Partner $partner, array $agreementIds): array
    {
        if ($agreementIds === []) {
            return [];
        }

        return array_values(AgreementAcceptance::query()
            ->where('acceptor_type', $partner->getMorphClass())
            ->where('acceptor_id', $partner->id)
            ->whereIn('agreement_id', $agreementIds)
            ->pluck('agreement_id')->map(fn (mixed $id): int => (int) $id)->all());
    }
}
