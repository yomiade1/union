<?php

declare(strict_types=1);

namespace Modules\Members\Policies;

use Modules\Identity\Models\User;
use Modules\Members\Models\DataRequest;

/**
 * A data file is downloaded by the person who asked for it and nobody else
 * (S3.20, ADR-036). Staff see requests in the admin panel but never the file.
 */
final class DataRequestPolicy
{
    public function download(User $user, DataRequest $request): bool
    {
        return $request->user_id === $user->id && $request->readyFile() !== null;
    }
}
