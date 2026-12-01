<?php

declare(strict_types=1);

namespace Modules\Members\Savings;

use Modules\Identity\Models\User;

/**
 * Where the savings record on Home comes from (MEM-06). NoSavingsYet until M6
 * binds a source that reads orders and redemptions.
 */
interface SavingsSource
{
    public function summary(User $user): SavingsSummary;
}
