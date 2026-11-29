<?php

declare(strict_types=1);

namespace Modules\Orgs\Actions;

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
use Modules\Orgs\Audit\OrgsAuditAction;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Notifications\OrgAdminInvited;
use Spatie\Permission\Models\Role;

/**
 * Makes someone an admin of an organisation by email (ORG-02). A union account
 * with that email gets the role there and an email; a new email gets an invited
 * union account and a signed link to set a password (identity.invitation.valid_hours).
 * Emails of staff, member or partner accounts are refused. The actor's rights are
 * checked by AddOrgMember ('system' for an approved application).
 */
final readonly class InviteOrgAdmin
{
    public function __construct(
        private ConnectionInterface $db,
        private Audit $audit,
        private AddOrgMember $addMember,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException when the email belongs to another kind of account
     */
    public function handle(User|string $actor, Organisation $org, string $name, string $email, Role $role): User
    {
        $email = mb_strtolower(trim($email));
        $existing = User::withTrashed()->where('email', $email)->first();
        if ($existing !== null && ($existing->type !== UserType::Union || $existing->trashed())) {
            throw ValidationException::withMessages(['email' => __('orgs.errors.email_other_account')]);
        }

        $user = $this->db->transaction(function () use ($actor, $org, $name, $email, $role, $existing): User {
            $user = $existing;
            if ($user === null) {
                $user = new User;
                $user->forceFill([
                    'type' => UserType::Union,
                    'status' => UserStatus::Invited,
                    'name' => trim($name),
                    'email' => $email,
                ])->save();
            }

            $this->addMember->handle($actor, $org, $user, $role);

            $this->audit->by($actor)->record(OrgsAuditAction::ADMIN_INVITED, $org, after: [
                'email' => Mask::email($email),
                'new_account' => $existing === null,
            ], meta: [
                'role' => $role->name,
                'user' => $user->ulid,
            ]);

            return $user;
        });

        $user->notify(new OrgAdminInvited(
            $org->name,
            Filament::getPanel('union')?->getLoginUrl() ?? url('/union/login'),
            $user->status === UserStatus::Invited ? InviteStaff::url($user) : null,
        ));

        return $user;
    }
}
