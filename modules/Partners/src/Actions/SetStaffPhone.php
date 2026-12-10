<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Phone\PhoneNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PhoneSignIn;

/**
 * Sets or clears the phone a person signs in with by text code (S5.09,
 * ADR-048): partners.team.manage at the partner; only for a role that may
 * sign in by phone (PhoneSignIn::eligible); a Nigerian mobile number; one
 * phone per partner, and a phone already used by another account is refused,
 * so a code always finds one account. Audit partners.team.phone_set (no
 * number).
 */
final readonly class SetStaffPhone
{
    public function __construct(private Audit $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException `phone`
     */
    public function handle(User $actor, PartnerUser $row, ?PhoneNumber $phone): void
    {
        $partner = $row->partner ?? throw new LogicException('The row has no partner.');
        if (! PartnerAccess::allows($actor, AddPartnerUser::TEAM_MANAGE, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }
        if ($phone !== null) {
            self::check($row, $phone);
        }

        $row->forceFill(['phone_e164' => $phone?->e164(), 'phone_hash' => $phone?->hash()])->save();
        $this->audit->by($actor)->record(PartnersAuditAction::TEAM_PHONE_SET, $partner, meta: [
            'partner' => $partner->ulid,
            'user' => $row->user->ulid ?? null,
            'phone_set' => $phone !== null,
        ]);
    }

    /**
     * @throws ValidationException `phone`
     */
    public static function check(PartnerUser $row, PhoneNumber $phone): void
    {
        if (! PhoneSignIn::eligible($row)) {
            throw ValidationException::withMessages(['phone' => __('partners.team.errors.phone_role')]);
        }
        if ($phone->region() !== 'NG' || ! $phone->isMobile()) {
            throw ValidationException::withMessages(['phone' => __('partners.team.errors.phone')]);
        }
        $taken = PartnerUser::query()->withoutGlobalScope(PartnerScope::class)->where('phone_hash', $phone->hash())
            ->whereKeyNot($row->id ?? 0)
            ->where(fn ($q) => $q->where('partner_id', $row->partner_id)->orWhere('user_id', '!=', $row->user_id))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['phone' => __('partners.team.errors.phone_taken')]);
        }
    }
}
