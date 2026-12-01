<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Brings the database in line with the module manifests. Safe to run any number of times.
 */
final class PlatformSyncCommand extends Command
{
    protected $signature = 'platform:sync';

    protected $description = 'Sync modules, help keys, settings, permissions and taxonomy terms from the module manifests';

    /** Commands that later slices add; each runs only once it exists. */
    private const array FOLLOW_UP = ['settings:sync', 'permissions:sync', 'terms:sync'];

    public function handle(ModuleRegistry $registry): int
    {
        $now = Carbon::now();
        $manifests = $registry->all();

        DB::transaction(function () use ($manifests, $now): void {
            $known = DB::table('modules')->pluck('version', 'name')->all();
            foreach ($manifests as $manifest) {
                if (! array_key_exists($manifest->name, $known)) {
                    DB::table('modules')->insert([
                        'name' => $manifest->name,
                        'enabled' => true,
                        'version' => $manifest->version,
                        'installed_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } elseif ($known[$manifest->name] !== $manifest->version) {
                    DB::table('modules')->where('name', $manifest->name)
                        ->update(['version' => $manifest->version, 'updated_at' => $now]);
                }
            }

            $seen = [];
            $existing = array_flip(DB::table('help_keys')->pluck('key')->all());
            foreach ($manifests as $manifest) {
                foreach ($manifest->helpKeys as $key) {
                    if (array_key_exists($key, $existing)) {
                        $seen[] = $key;

                        continue;
                    }
                    DB::table('help_keys')->insert([
                        'key' => $key,
                        'module' => $manifest->name,
                        'last_seen_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $existing[$key] = true;
                }
            }

            foreach (array_chunk($seen, 500) as $chunk) {
                DB::table('help_keys')->whereIn('key', $chunk)->update(['last_seen_at' => $now]);
            }
        });

        $registry->refresh();
        $this->components->info('Modules and help keys synced ('.count($manifests).' modules).');

        foreach (self::FOLLOW_UP as $command) {
            if ($this->getApplication()?->has($command) === true) {
                $this->call($command);
            }
        }

        return self::SUCCESS;
    }
}
