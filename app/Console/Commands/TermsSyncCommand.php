<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Command;
use Modules\Core\Taxonomy\SyncTerms;

/**
 * Adds the default taxonomy terms declared in module manifests (never changes
 * or deletes one). Safe to run any number of times.
 */
final class TermsSyncCommand extends Command
{
    protected $signature = 'terms:sync';

    protected $description = 'Add the default taxonomy terms declared in module manifests';

    public function handle(SyncTerms $sync, ModuleRegistry $registry): int
    {
        $added = $sync->handle($registry);

        $this->components->info("Terms synced ({$added} added).");

        return self::SUCCESS;
    }
}
