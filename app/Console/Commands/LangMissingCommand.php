<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Modules\Core\Translation\Catalogue;

/**
 * Lists keys that exist in English but are missing or still English (untranslated)
 * in another locale, per module. Saved overrides count as translations.
 */
final class LangMissingCommand extends Command
{
    protected $signature = 'lang:missing {--locale= : Check one locale only} {--fail : Exit with 1 when any key is missing}';

    protected $description = 'List untranslated lang keys per locale and module';

    public function handle(Catalogue $catalogue): int
    {
        $locales = array_values(array_diff(Catalogue::locales(), [Catalogue::SOURCE]));
        $only = $this->option('locale');
        if (is_string($only) && $only !== '') {
            if (! in_array($only, $locales, true)) {
                $this->error("Unknown locale [{$only}]. Use one of: ".implode(', ', $locales).'.');

                return self::INVALID;
            }
            $locales = [$only];
        }

        $total = 0;
        foreach ($locales as $locale) {
            foreach ($catalogue->missing($locale) as $module => $keys) {
                $this->line("{$locale} {$module}: ".count($keys).' missing');
                foreach ($keys as $key) {
                    $this->line("  {$key}");
                }
                $total += count($keys);
            }
        }

        $this->line($total === 0 ? 'No missing keys.' : "{$total} missing in total.");

        return $total > 0 && $this->option('fail') ? self::FAILURE : self::SUCCESS;
    }
}
