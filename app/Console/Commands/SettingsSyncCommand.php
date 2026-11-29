<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Settings\SettingsRegistry;
use Illuminate\Console\Command;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Checks every module's setting definitions and flags stored values that no
 * definition declares any more. Values are never deleted. Safe to run any number of times.
 */
final class SettingsSyncCommand extends Command
{
    protected $signature = 'settings:sync';

    protected $description = 'Check setting definitions from every module and flag orphaned stored values';

    public function handle(SettingsRegistry $registry, ValidationFactory $validation): int
    {
        try {
            $definitions = $registry->all();
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($definitions as $key => $definition) {
            if ($definition->default !== null && $validation->make(['value' => $definition->default], $definition->validationRules())->fails()) {
                $this->components->error("The default of setting [{$key}] fails its own rules.");

                return self::FAILURE;
            }
        }

        $keys = array_keys($definitions);
        $now = Carbon::now();

        [$orphaned, $restored] = DB::transaction(fn (): array => [
            DB::table('settings')->whereNull('orphaned_at')->whereNotIn('key', $keys)
                ->update(['orphaned_at' => $now, 'updated_at' => $now]),
            DB::table('settings')->whereNotNull('orphaned_at')->whereIn('key', $keys)
                ->update(['orphaned_at' => null, 'updated_at' => $now]),
        ]);

        $this->components->info(sprintf(
            'Settings synced: %d definitions, %d newly orphaned, %d restored.',
            count($definitions),
            $orphaned,
            $restored,
        ));

        return self::SUCCESS;
    }
}
