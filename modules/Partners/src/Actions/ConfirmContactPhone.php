<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Phone\PhoneNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Modules\Core\Audit\Audit;
use Modules\Identity\Actions\CheckPhoneCode;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PartnerAccess;

/**
 * Confirms a partner's contact phone with the code texted to it (S4.06,
 * PTR-01). Only someone who may change the business details there may do it.
 */
final readonly class ConfirmContactPhone
{
    public const string BUSINESS_MANAGE = 'partners.business.manage';

    public function __construct(private CheckPhoneCode $check, private Audit $audit) {}

    /**
     * @throws AuthorizationException
     * @throws CodeCheckFailed
     */
    public function handle(User $actor, Partner $partner, string $code, string $ip): void
    {
        if (! PartnerAccess::allows($actor, self::BUSINESS_MANAGE, $partner)) {
            throw new AuthorizationException(__('core.errors.not_allowed'));
        }

        $this->check->handle(PhoneNumber::fromE164($partner->contact_phone_e164), $code, $ip);

        $partner->forceFill(['contact_phone_confirmed_at' => Carbon::now()])->save();
        $this->audit->by($actor)->record(PartnersAuditAction::PARTNER_PHONE_CONFIRMED, $partner);
    }
}
