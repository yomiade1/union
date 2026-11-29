<?php

declare(strict_types=1);

namespace Modules\Core\Install\Steps;

use Modules\Core\Actions\CompleteInstall;
use Modules\Identity\Models\User;

/**
 * Step 6: a summary, then CompleteInstall. The owner signs in next and sets up
 * an authenticator app (the admin panel asks for it).
 */
final readonly class Finish
{
    public function __construct(private CompleteInstall $complete) {}

    /**
     * @return array{owner: string, email: string, name: string, mail: string}
     */
    public function summary(User $owner, bool $mailConfirmed): array
    {
        return [
            'owner' => (string) $owner->name,
            'email' => (string) $owner->email,
            'name' => (string) brand('name'),
            'mail' => __($mailConfirmed ? 'core.install.finish.mail_confirmed' : 'core.install.finish.mail_skipped'),
        ];
    }

    public function complete(User $owner, bool $mailConfirmed): void
    {
        $this->complete->handle($owner, $mailConfirmed);
    }
}
