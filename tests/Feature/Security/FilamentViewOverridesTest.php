<?php

declare(strict_types=1);

/*
 * resources/views/vendor holds copies of Filament views changed to run under the
 * CSP-safe Alpine build (ADR-014). When Filament changes one of the originals,
 * this fails: copy the new vendor view, make the marked change again, and
 * update the hash here.
 */
it('overrides Filament views that are unchanged upstream', function (string $vendor, string $hash, string $override) {
    expect(hash_file('sha256', base_path($vendor)))->toBe($hash)
        ->and(file_exists(resource_path('views/vendor/'.$override)))->toBeTrue();
})->with([
    'page' => ['vendor/filament/filament/resources/views/components/page/index.blade.php', 'f008ef440aa811d39d08cae9dc040414464a3ba8111b4289ff19d4b89c5bde0c', 'filament-panels/components/page/index.blade.php'],
    'theme switcher' => ['vendor/filament/filament/resources/views/components/theme-switcher/index.blade.php', 'f76e3396889d1baa26256c1d367209c4d0ba552a16ba2aace014d6fe575743a9', 'filament-panels/components/theme-switcher/index.blade.php'],
    'database notifications' => ['vendor/filament/notifications/resources/views/database-notifications.blade.php', '140ee98119bc156abdb504fc13525b5bbdd59f0200be3d808581d4937af3e7ac', 'filament-notifications/database-notifications.blade.php'],
    'action modal' => ['vendor/filament/actions/resources/views/action-modal.blade.php', 'ae679f69436eda0c7fc2080b61f166427c4cb11a3a8a3e6a6f3c1934745cdf32', 'filament-actions/action-modal.blade.php'],
]);
