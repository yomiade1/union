<?php

declare(strict_types=1);

namespace Modules\Identity\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * A sensitive action was tried without a recent password check.
 */
final class ReauthenticationRequired extends AuthorizationException
{
    public function __construct()
    {
        parent::__construct(__('identity.reauth.required'));
    }
}
