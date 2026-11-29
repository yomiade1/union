<?php

declare(strict_types=1);

namespace Modules\Core\Actions;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Core\Audit\Audit;
use Modules\Core\Audit\AuditAction;
use Modules\Core\Install\InstallState;
use Modules\Core\Install\Steps\Owner;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Roles;

/**
 * Ends setup: records when it finished (`core.installed_at`), keeps a warning
 * for the health page when the test email was skipped, and audits it as the
 * `installer`. From then on the installer answers 404.
 */
final readonly class CompleteInstall
{
    public function __construct(
        private UpdateSetting $update,
        private Audit $audit,
        private ConnectionResolverInterface $db,
        private InstallState $state,
    ) {}

    /**
     * @throws ValidationException when another window holds the installer lock
     * @throws LogicException when setup has already finished or the owner is not an Owner
     */
    public function handle(User $owner, bool $mailConfirmed): void
    {
        $lock = Cache::lock(Owner::LOCK, Owner::LOCK_SECONDS);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['form' => __('core.install.errors.busy')]);
        }

        try {
            if ($this->state->installed()) {
                throw new LogicException('Setup has already finished.');
            }
            if (! User::role(Roles::OWNER, Roles::GUARD)->whereKey($owner->id)->exists()) {
                throw new LogicException('Setup needs an owner account first.');
            }

            $this->db->connection()->transaction(function () use ($owner, $mailConfirmed): void {
                $at = Carbon::now()->toIso8601String();

                $this->update->handle('installer', 'core.mail.test_skipped', ! $mailConfirmed);
                $this->update->handle('installer', 'core.installed_at', $at);

                $this->audit->by('installer')->record(AuditAction::INSTALL_COMPLETED, $owner, after: [
                    'installed_at' => $at,
                    'mail' => $mailConfirmed ? 'confirmed' : 'skipped',
                ]);
            });
        } finally {
            $lock->release();
        }
    }
}
