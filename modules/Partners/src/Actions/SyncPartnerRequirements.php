<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Requirements\RequirementResolver;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Keeps a partner's partner_requirements rows in step with the requirement
 * sets (S4.10, ADR-039): a row for each resolved key, `applies` false on rows
 * no set asks for any more (true again when one does), `requirement_id` the
 * winning requirement. Never deletes a row or changes a status. A row added for
 * a live partner whose requirement was created after it went live gets
 * `due_at` = now + partners.requirements.grace_days. Returns the keys added.
 */
final readonly class SyncPartnerRequirements
{
    public function __construct(
        private ConnectionInterface $db,
        private RequirementResolver $resolver,
    ) {}

    /**
     * @return list<string>
     */
    public function handle(Partner $partner): array
    {
        return $this->db->transaction(function () use ($partner): array {
            // One sync per partner at a time.
            Partner::query()->withoutGlobalScopes()->whereKey($partner->id)->lockForUpdate()->first(['id']);

            $resolved = $this->resolver->for($partner);
            $rows = PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)
                ->where('partner_id', $partner->id)->get()->keyBy('requirement_key');

            $graceDays = setting('partners.requirements.grace_days');
            $grace = is_int($graceDays) ? $graceDays : 30;
            $wentLive = $partner->isLive() ? $partner->went_live_at : null;

            $added = [];
            $keys = [];
            foreach ($resolved as $requirement) {
                $keys[] = $requirement->key;
                $row = $rows->get($requirement->key);
                if ($row instanceof PartnerRequirement) {
                    $row->forceFill(['applies' => true, 'requirement_id' => $requirement->requirementId]);
                    if ($row->isDirty()) {
                        $row->save();
                    }

                    continue;
                }

                $late = $wentLive !== null && $requirement->createdAt->gt($wentLive);
                (new PartnerRequirement)->forceFill([
                    'partner_id' => $partner->id,
                    'requirement_key' => $requirement->key,
                    'requirement_id' => $requirement->requirementId,
                    'due_at' => $late ? Carbon::now()->addDays($grace) : null,
                ])->save();
                $added[] = $requirement->key;
            }

            PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)
                ->where('partner_id', $partner->id)
                ->where('applies', true)
                ->whereNotIn('requirement_key', $keys)
                ->update(['applies' => false, 'updated_at' => Carbon::now()]);

            return $added;
        });
    }
}
