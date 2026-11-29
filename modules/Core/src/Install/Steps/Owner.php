<?php

declare(strict_types=1);

namespace Modules\Core\Install\Steps;

use App\Support\Security\Mask;
use Database\Seeders\RolesSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\Audit;
use Modules\Core\Audit\AuditAction;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Roles;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Step 3: the first staff account, active, email confirmed, with the Owner role
 * (which holds every permission). There is only ever one installer owner: a
 * second window waits for the lock, and an owner made by another window is
 * kept unless the same email address is given again.
 */
final readonly class Owner
{
    public const string LOCK = 'install';

    public const int LOCK_SECONDS = 30;

    public function __construct(
        private ConnectionResolverInterface $db,
        private ValidationFactory $validation,
        private Kernel $artisan,
        private Audit $audit,
    ) {}

    /**
     * @param  array{name: string, email: string, password: string, password_confirmation: string}  $input
     *
     * @throws ValidationException
     */
    public function save(array $input): User
    {
        $input['email'] = mb_strtolower(trim($input['email']));
        $input['name'] = trim($input['name']);

        $this->validation->make($input, [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [], [
            'name' => __('core.install.owner.name'),
            'email' => __('core.install.owner.email'),
            'password' => __('core.install.owner.password'),
        ])->validate();

        $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['form' => __('core.install.errors.busy')]);
        }

        try {
            $this->ensureRoles();

            return $this->db->connection()->transaction(fn (): User => $this->write($input));
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array{name: string, email: string, password: string, password_confirmation: string}  $input
     */
    private function write(array $input): User
    {
        $existing = User::query()->withTrashed()->where('email', $input['email'])->first();
        $owner = User::role(Roles::OWNER, Roles::GUARD)->first();

        if ($owner instanceof User && $owner->email !== $input['email']) {
            throw ValidationException::withMessages(['email' => __('core.install.errors.owner_exists')]);
        }
        if ($existing instanceof User && ! $existing->is($owner)) {
            throw ValidationException::withMessages(['email' => __('core.install.errors.email_taken')]);
        }

        $user = $owner ?? new User;
        $before = $user->exists ? ['name' => $user->name] : [];
        $user->forceFill([
            'type' => UserType::Staff,
            'status' => UserStatus::Active,
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'email_verified_at' => Carbon::now(),
            'locale' => app()->getLocale(),
        ])->save();

        $user->syncRoles([Roles::OWNER]);

        $this->audit->by('installer')->record(AuditAction::INSTALL_OWNER_SAVED, $user, $before, [
            'name' => $user->name,
            'email' => Mask::email($user->email ?? ''),
            'roles' => [Roles::OWNER],
        ]);

        return $user;
    }

    /** The roles and permissions exist before the owner is given them. */
    private function ensureRoles(): void
    {
        if (Role::query()->where('name', Roles::OWNER)->where('guard_name', Roles::GUARD)->exists()) {
            return;
        }

        $this->artisan->call('platform:sync');
        (new RolesSeeder)->run();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
