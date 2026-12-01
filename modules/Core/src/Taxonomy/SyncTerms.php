<?php

declare(strict_types=1);

namespace Modules\Core\Taxonomy;

use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Modules\Core\Settings\Schema;

/**
 * Adds the default terms that module manifests declare (S4.01, ADR-037). A term
 * already stored (same taxonomy and slug) is never changed, so names owners edit
 * stay; terms no manifest declares are left alone. Safe to run any number of times.
 */
final class SyncTerms
{
    /**
     * @return int the number of terms added
     */
    public function handle(ModuleRegistry $registry): int
    {
        $locales = $this->locales();

        return DB::transaction(function () use ($registry, $locales): int {
            $existing = [];
            foreach (DB::table('terms')->get(['taxonomy', 'slug']) as $row) {
                $existing[$row->taxonomy.'.'.$row->slug] = true;
            }

            $added = 0;
            foreach ($registry->all() as $manifest) {
                foreach ($manifest->terms as $taxonomy => $items) {
                    foreach ($items as $position => $item) {
                        if (array_key_exists($taxonomy.'.'.$item['slug'], $existing)) {
                            continue;
                        }

                        $name = [];
                        foreach ($locales as $locale) {
                            $name[$locale] = (string) __($item['name'], [], $locale);
                        }

                        $term = new Term;
                        $term->forceFill([
                            'taxonomy' => $taxonomy,
                            'slug' => $item['slug'],
                            'name' => $name,
                            'sort' => $item['sort'] ?? ($position + 1) * 10,
                            'icon' => $item['icon'],
                        ])->save();

                        $existing[$taxonomy.'.'.$item['slug']] = true;
                        $added++;
                    }
                }
            }

            return $added;
        });
    }

    /**
     * The configured locales (always including English, the fallback when reading).
     *
     * @return list<string>
     */
    private function locales(): array
    {
        $configured = setting('core.locales');
        $locales = is_array($configured) ? array_values(array_filter($configured, 'is_string')) : Schema::LOCALES;

        return array_values(array_unique(['en', ...$locales]));
    }
}
