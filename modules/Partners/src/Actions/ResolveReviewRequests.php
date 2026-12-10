<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use Illuminate\Support\Carbon;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\PartnerField;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Models\ReviewRequest;
use Modules\Partners\Reviews\FieldOwners;
use Modules\Partners\Scopes\PartnerScope;

/**
 * Closes the change requests a partner has dealt with (S5.06): a task request
 * once the task is done again (submitted, passed or waived); a field request
 * once the field was saved since the request (its partners.partner.updated
 * audit entry), or for the CAC and tax numbers once their check task is done
 * again. Returns how many were resolved. Cheap when nothing is open.
 */
final readonly class ResolveReviewRequests
{
    public function handle(Partner $partner): int
    {
        $open = ReviewRequest::openFor($partner)->get();
        if ($open->isEmpty()) {
            return 0;
        }

        $rows = PartnerRequirement::query()->withoutGlobalScope(PartnerScope::class)
            ->where('partner_id', $partner->id)->where('applies', true)->get()->keyBy('requirement_key');
        $done = fn (?string $key): bool => $key !== null && ($rows->get($key)?->status->isDone() ?? false);

        $resolved = 0;
        foreach ($open as $request) {
            $field = $request->isTask() ? null : PartnerField::tryFrom($request->key);
            $ok = match (true) {
                $request->isTask() => $done($request->key),
                $field === null => false,
                FieldOwners::byCheck($field) => $done(FieldOwners::of($partner, $field)),
                default => self::savedSince($partner, $field, $request),
            };
            if ($ok) {
                $request->forceFill(['resolved_at' => Carbon::now()])->save();
                $resolved++;
            }
        }

        return $resolved;
    }

    private static function savedSince(Partner $partner, PartnerField $field, ReviewRequest $request): bool
    {
        return AuditEntry::query()
            ->where('action', PartnersAuditAction::PARTNER_UPDATED)
            ->where('subject_type', $partner->getMorphClass())
            ->where('subject_id', (string) $partner->id)
            ->where('created_at', '>=', $request->created_at)
            ->whereJsonContains('after->fields', $field->value)
            ->exists();
    }
}
