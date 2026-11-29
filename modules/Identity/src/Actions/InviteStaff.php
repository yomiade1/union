<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use App\Support\Security\Mask;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Audit\IdentityAuditAction;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\StaffInvited;
use Modules\Identity\Support\Reauthentication;

/**
 * Creates an invited staff user and emails them a signed link to set a password
 * (valid identity.invitation.valid_hours). Needs identity.staff.manage and a recent
 * password check.
 */
final readonly class InviteStaff
{
    public function __construct(
        private Audit $audit,
        private Reauthentication $reauthentication,
        private ConnectionResolverInterface $db,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException when the email address is taken
     */
    public function handle(User $actor, string $name, string $email): User
    {
        if (! $actor->can('identity.staff.manage')) {
            throw new AuthorizationException(__('identity.errors.not_allowed'));
        }
        $this->reauthentication->ensureRecent();

        $email = mb_strtolower(trim($email));
        if (User::withTrashed()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => __('identity.invitation.email_taken')]);
        }

        $user = $this->db->connection()->transaction(function () use ($actor, $name, $email): User {
            $user = new User;
            $user->forceFill([
                'type' => UserType::Staff,
                'status' => UserStatus::Invited,
                'name' => trim($name),
                'email' => $email,
            ])->save();

            $this->audit->by($actor)->record(IdentityAuditAction::STAFF_INVITED, $user, after: [
                'name' => $user->name,
                'email' => Mask::email($email),
                'status' => $user->status->value,
            ]);

            return $user;
        });

        $user->notify(new StaffInvited(self::url($user)));

        return $user;
    }

    /**
     * The signed link an invited user opens to set their password.
     */
    public static function url(User $user): string
    {
        return URL::temporarySignedRoute(
            'identity.invitation.accept',
            Carbon::now()->addHours((int) setting('identity.invitation.valid_hours')),
            ['user' => $user->ulid],
        );
    }
}
