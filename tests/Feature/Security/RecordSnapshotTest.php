<?php

declare(strict_types=1);

use App\Support\Filament\KeepsRecordOutOfSnapshot;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\ViewRecord;
use Symfony\Component\Finder\Finder;

/**
 * Filament View and Edit record pages put every record attribute into the
 * Livewire snapshot unless the page says otherwise: each one must use the trait.
 */
it('has every View and Edit record page keep the record out of the snapshot', function () {
    $pages = [];
    foreach ((new Finder)->files()->in([base_path('app'), base_path('modules')])->name('*.php')->notPath('tests') as $file) {
        if (preg_match('/^namespace\s+([^;]+);/m', $file->getContents(), $ns) !== 1
            || preg_match('/^(?:final\s+|abstract\s+)?class\s+(\w+)\s+extends\s+(ViewRecord|EditRecord)\b/m', $file->getContents(), $class) !== 1) {
            continue;
        }
        $pages[] = $ns[1].'\\'.$class[1];
    }

    expect(count($pages))->toBeGreaterThanOrEqual(14);
    foreach ($pages as $page) {
        expect(is_subclass_of($page, ViewRecord::class) || is_subclass_of($page, EditRecord::class))->toBeTrue()
            ->and(array_key_exists(KeepsRecordOutOfSnapshot::class, class_uses_recursive($page)))->toBeTrue($page.' must use KeepsRecordOutOfSnapshot');
    }
});
