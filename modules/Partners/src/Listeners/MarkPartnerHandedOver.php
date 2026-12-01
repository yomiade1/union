<?php

declare(strict_types=1);

namespace Modules\Partners\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerRoles;

/**
 * The first sign-in of a Partner owner at a partner our team set up (S4.24,
 * PARTNERS §14) hands it over: handed_over_at is set once, audited
 * partners.partner.handed_over (partner, user). Not queued: one query for
 * people who own no assisted partner waiting to be handed over.
 */
final readonly class MarkPartnerHandedOver
{
    public function __construct(private Audit $audit) {}

    public function handle(Login $event): void
    {
        $user = $event->user;
        if (! $user instanceof User || $user->type !== UserType::Partner) {
            return;
        }

        try {
            $owner = PartnerRoles::find(PartnerRoles::OWNER);
        } catch (ModelNotFoundException) {
            return; // no partner roles yet
        }

        $partners = Partner::query()->withoutGlobalScope(PartnerScope::class)
            ->where('assisted', true)->whereNull('handed_over_at')
            ->whereIn('id', PartnerUser::query()->withoutGlobalScope(PartnerScope::class)->select('partner_id')
                ->where('user_id', $user->id)
                ->where('status', PartnerUserStatus::Active->value)
                ->where('role_id', $owner->id))
            ->get();

        foreach ($partners as $partner) {
            $set = Partner::query()->withoutGlobalScope(PartnerScope::class)->whereKey($partner->id)->whereNull('handed_over_at')
                ->update(['handed_over_at' => now()]);
            if ($set === 1) {
                $this->audit->by($user)->record(PartnersAuditAction::PARTNER_HANDED_OVER, $partner, meta: [
                    'partner' => $partner->ulid,
                    'user' => $user->ulid,
                ]);
            }
        }
    }
}
