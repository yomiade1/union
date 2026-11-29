<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Modules\ModuleLoader;
use Illuminate\Console\Command;

final class ModulesCacheCommand extends Command
{
    protected $signature = 'modules:cache';

    protected $description = 'Cache the module manifests';

    public function handle(ModuleLoader $loader): int
    {
        $loader->clearCache();
        $count = $loader->writeCache();

        $this->components->info("Module manifests cached ({$count}).");

        return self::SUCCESS;
    }
}
