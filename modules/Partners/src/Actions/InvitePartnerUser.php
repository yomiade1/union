<?php

declare(strict_types=1);

namespace Modules\Partners\Actions;

use App\Support\Phone\PhoneNumber;
use App\Support\Security\Mask;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Actions\InviteStaff;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Messaging\Jobs\SendSms;
use Modules\Partners\Audit\PartnersAuditAction;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Notifications\PartnerUserInvited;
use Modules\Partners\Scopes\PartnerScope;
use Modules\Partners\Support\PhoneSignIn;
use Spatie\Permission\Models\Role;

/**
 * Adds someone to a partner's team by email (S4.07, S4.24), like InviteOrgAdmin:
 * a partner account with that email gets the role; a new email gets an invited
 * partner account and a signed link to set a password
 * (identity.invitation.valid_hours); an email of another kind of account is
 * refused. AddPartnerUser checks the actor's rights. With $notify false the
 * caller sends its own email (Invite to finish, S4.24).
 */
final readonly class InvitePartnerUser
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private AddPartnerUser $addPartnerUser,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException when the email belongs to another kind of account
     */
    /**
     * @param  list<int>  $locationIds  the shops they work at when not all (S5.08)
     */
    public function handle(User|string $actor, Partner $partner, string $name, string $email, Role $role, bool $notify = true,
        bool $allLocations = true, array $locationIds = []): User
    {
        $email = mb_strtolower(trim($email));
        $existing = User::withTrashed()->where('email', $email)->first();
        if ($existing !== null && ($existing->type !== UserType::Partner || $existing->trashed())) {
            throw ValidationException::withMessages(['email' => __('partners.errors.other_account_type')]);
        }

        $user = $this->db->transaction(function () use ($actor, $partner, $name, $email, $role, $existing, $allLocations, $locationIds): User {
            $user = $existing;
            if ($user === null) {
                $user = new User;
                $user->forceFill([
                    'type' => UserType::Partner,
                    'status' => UserStatus::Invited,
                    'name' => trim($name),
                    'email' => $email,
                ])->save();
            }

            $this->addPartnerUser->handle($actor, $partner, $user, $role, $allLocations, $locationIds);

            $this->audit->by($actor)->record(PartnersAuditAction::PARTNER_USER_INVITED, $partner, after: [
                'email' => Mask::email($email),
                'new_account' => $existing === null,
            ], meta: [
                'role' => $role->name,
                'user' => $user->ulid,
            ]);

            return $user;
        });

        if (! $notify) {
            return $user;
        }

        $user->notify((new PartnerUserInvited(
            $partner->trading_name,
            Filament::getPanel('partner')?->getLoginUrl() ?? url('/partner/login'),
            $user->status === UserStatus::Invited ? InviteStaff::url($user) : null,
        ))->afterCommit());

        return $user;
    }

    /**
     * Adds a person by phone for a role that may sign in by phone (S5.09, ADR-048): an active partner account with no
     * email (or the account that already uses this phone at another partner), the phone on the row, and a text with
     * the sign-in address and no code.
     *
     * @param  list<int>  $locationIds
     *
     * @throws AuthorizationException
     * @throws ValidationException `phone` or `role`
     */
    public function byPhone(User $actor, Partner $partner, string $name, PhoneNumber $phone, Role $role, bool $allLocations = true, array $locationIds = []): User
    {
        $permissions = array_values(array_map(fn (mixed $p): string => (string) $p, $role->permissions()->pluck('name')->all()));
        if (! PhoneSignIn::roleEligible($permissions)) {
            throw ValidationException::withMessages(['role' => __('partners.team.errors.phone_role')]);
        }

        $user = $this->db->transaction(function () use ($actor, $partner, $name, $phone, $role, $allLocations, $locationIds): User {
            $existing = PartnerUser::query()->withoutGlobalScope(PartnerScope::class)->where('phone_hash', $phone->hash())->first();
            if ($existing !== null && $existing->partner_id === $partner->id) {
                throw ValidationException::withMessages(['phone' => __('partners.team.errors.phone_taken')]);
            }
            $user = $existing?->user;
            if ($user === null) {
                $user = new User;
                $user->forceFill(['type' => UserType::Partner, 'status' => UserStatus::Active, 'name' => trim($name), 'email' => null])->save();
            }

            $row = $this->addPartnerUser->handle($actor, $partner, $user, $role, $allLocations, $locationIds);
            $row->setRelation('user', $user);
            SetStaffPhone::check($row, $phone);
            $row->forceFill(['phone_e164' => $phone->e164(), 'phone_hash' => $phone->hash()])->save();

            $this->audit->by($actor)->record(PartnersAuditAction::PARTNER_USER_INVITED, $partner, after: [
                'phone_set' => true,
                'new_account' => $existing === null,
            ], meta: [
                'role' => $role->name,
                'user' => $user->ulid,
            ]);

            return $user;
        });

        $host = (string) parse_url(route('partners.staff_sign_in'), PHP_URL_HOST);
        $text = (string) __('partners.sms.staff_invited', ['brand' => brand('name'), 'business' => $partner->trading_name, 'host' => $host]);
        SendSms::dispatch($phone->e164(), $text)->onQueue('messages')->afterCommit();

        return $user;
    }
}
