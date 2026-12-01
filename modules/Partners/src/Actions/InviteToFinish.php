<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Security\Mask;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Actions\InviteStaff;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Enums\PartnerStatus;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Notifications\PartnerInvitedToFinish;
use Modules\Partners\Support\PartnerRoles;

/**
 * "Invite to finish" (S4.24, PTR-13, PARTNERS §14): staff with
 * partners.partners.manage hand a partner they set up (an assisted draft) to
 * its owner. InvitePartnerUser adds a Partner owner (a new invited account,
 * or the role for an existing partner account); the owner gets
 * PartnerInvitedToFinish (set your password, then the portal sign-in) instead
 * of the team invitation. resend() sends a fresh link to the invited owner
 * who has not set a password yet. Audit partners.partner.invited_to_finish
 * (after: email masked; meta partner, user).
 */
final readonly class InviteToFinish
{
    public function __construct(private Audit $audit, private InvitePartnerUser $invite) {}

    /**
     * @throws AuthorizationException
     * @throws LogicException when the partner is not an assisted draft
     * @throws ValidationException email (another kind of account)
     */
    public function handle(User $staff, Partner $partner, string $name, string $email): User
    {
        self::authorise($staff, $partner);
        $name = trim($name);
        $email = mb_strtolower(trim($email));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            throw ValidationException::withMessages(['name' => __('partners.apply.errors.contact_name')]);
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['email' => __('partners.apply.errors.email')]);
        }

        $user = $this->invite->handle($staff, $partner, $name, $email, PartnerRoles::find(PartnerRoles::OWNER), notify: false);
        $this->send($staff, $partner, $user);

        return $user;
    }

    /**
     * A fresh link for the owner who was invited and has not set a password yet.
     *
     * @throws AuthorizationException
     * @throws LogicException when there is no such owner
     */
    public function resend(User $staff, Partner $partner): User
    {
        self::authorise($staff, $partner);
        $user = self::invitedOwner($partner);
        if ($user === null) {
            throw new LogicException('Nobody is waiting to set a password for this partner.');
        }
        $this->send($staff, $partner, $user);

        return $user;
    }

    /**
     * The invited owner who has not set a password yet, if any.
     */
    public static function invitedOwner(Partner $partner): ?User
    {
        return User::query()
            ->where('users.type', UserType::Partner)
            ->where('users.status', UserStatus::Invited)
            ->join('partner_user', 'partner_user.user_id', '=', 'users.id')
            ->where('partner_user.partner_id', $partner->id)
            ->where('partner_user.status', PartnerUserStatus::Active->value)
            ->where('partner_user.role_id', PartnerRoles::find(PartnerRoles::OWNER)->id)
            ->orderBy('users.id')
            ->first(['users.*']);
    }

    /**
     * Staff with partners.partners.manage, for an assisted partner still in draft.
     *
     * @throws AuthorizationException
     * @throws LogicException
     */
    public static function authorise(User $staff, Partner $partner): void
    {
        CreatePartnerOnBehalf::authorise($staff);
        if (! self::open($partner)) {
            throw new LogicException('Only a partner our team set up, still in draft, can be invited to finish.');
        }
    }

    public static function open(Partner $partner): bool
    {
        return $partner->assisted && $partner->status === PartnerStatus::Draft;
    }

    private function send(User $staff, Partner $partner, User $user): void
    {
        $user->notify(new PartnerInvitedToFinish(
            $partner->trading_name,
            Filament::getPanel('partner')?->getLoginUrl() ?? url('/partner/login'),
            $user->status === UserStatus::Invited ? InviteStaff::url($user) : null,
        ));

        $this->audit->by($staff)->record(PartnersAuditAction::PARTNER_INVITED_TO_FINISH, $partner, after: [
            'email' => Mask::email((string) $user->email),
        ], meta: [
            'partner' => $partner->ulid,
            'user' => $user->ulid,
        ]);
    }
}
