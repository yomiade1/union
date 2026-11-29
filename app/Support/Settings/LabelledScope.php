<?php

declare(strict_types=1);

namespace App\Support\Settings;

/**
 * A setting level with a name people can read, for "Inherited from :name" and
 * "Locked by :name" in the admin panel.
 */
interface LabelledScope
{
    public function settingScopeLabel(): string;
}
