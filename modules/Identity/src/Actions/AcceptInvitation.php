<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Identity\Audit\IdentityAuditAction;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use SensitiveParameter;

/**
 * An invited staff user sets their password: the email address is then verified
 * and the account active. The panel asks for authenticator app setup at first sign-in.
 */
final readonly class AcceptInvitation
{
    public function __construct(
        private Audit $audit,
        private ValidationFactory $validation,
        private ConnectionResolverInterface $db,
    ) {}

    /**
     * @throws AuthorizationException when the invitation was already used or the user is not invited
     * @throws ValidationException when the password is too weak or does not match
     */
    public function handle(User $user, #[SensitiveParameter] string $password, #[SensitiveParameter] string $confirmation): User
    {
        if ($user->status !== UserStatus::Invited) {
            throw new AuthorizationException(__('identity.invitation.used'));
        }

        $this->validation->make(
            ['password' => $password, 'password_confirmation' => $confirmation],
            ['password' => ['required', 'string', 'confirmed', Password::defaults()]],
        )->validate();

        $this->db->connection()->transaction(function () use ($user, $password): void {
            $user->forceFill([
                'password' => $password,
                'email_verified_at' => Carbon::now(),
                'status' => UserStatus::Active,
            ])->save();

            $this->audit->by($user)->record(IdentityAuditAction::INVITATION_ACCEPTED, $user,
                ['status' => UserStatus::Invited->value],
                ['status' => UserStatus::Active->value],
            );
        });

        return $user;
    }
}
