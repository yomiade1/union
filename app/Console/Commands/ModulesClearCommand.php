<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Modules\ModuleLoader;
use Illuminate\Console\Command;

final class ModulesClearCommand extends Command
{
    protected $signature = 'modules:clear';

    protected $description = 'Remove the module manifest cache';

    public function handle(ModuleLoader $loader): int
    {
        $loader->clearCache();

        $this->components->info('Module manifest cache cleared.');

        return self::SUCCESS;
    }
}
