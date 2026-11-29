<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Actions\ExportTranslations;
use Modules\Core\Actions\ImportTranslations;
use Modules\Core\Actions\SaveTranslation;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Panels\Admin\Pages\TranslationsPage;
use Modules\Core\Translation\ImportFailed;
use Modules\Core\Translation\InvalidTranslation;

it('uses a saved override before the lang file', function () {
    $user = $this->staff(['core.translations.manage']);

    app(SaveTranslation::class)->handle($user, 'en', 'core.panels.nav.system', 'Platform tools', 'reviewed');

    expect(__('core.panels.nav.system'))->toBe('Platform tools')
        ->and(DB::table('translations')->where('key', 'core.panels.nav.system')->value('status'))->toBe('reviewed')
        ->and(AuditEntry::query()->where('action', 'core.translation.updated')->sole()->after)->toBe(['value' => 'Platform tools', 'status' => 'reviewed']);
});

it('forgets the cached overrides when wording is saved', function () {
    $user = $this->staff(['core.translations.manage']);
    app(SaveTranslation::class)->handle($user, 'yo', 'core.panels.nav.system', 'Ètò', 'draft');

    expect(__('core.panels.nav.system', [], 'yo'))->toBe('Ètò');

    // Loaded into the cache and the translator; a second save must replace both.
    app(SaveTranslation::class)->handle($user, 'yo', 'core.panels.nav.system', 'Ètò ìṣàkóso', 'reviewed');
    expect(__('core.panels.nav.system', [], 'yo'))->toBe('Ètò ìṣàkóso');

    // An empty value removes the override.
    app(SaveTranslation::class)->handle($user, 'yo', 'core.panels.nav.system', '', 'draft');
    expect(__('core.panels.nav.system', [], 'yo'))->toBe('System')
        ->and(DB::table('translations')->count())->toBe(0);
});

it('falls back to English for keys a locale does not have', function () {
    app()->setLocale('ha');

    expect(__('core.panels.nav.system'))->toBe('System')
        ->and(__('validation.required', ['attribute' => 'name']))->toBe('The name field is required.');
});

it('refuses wording whose placeholders do not match English', function () {
    $user = $this->staff(['core.translations.manage']);

    expect(fn () => app(SaveTranslation::class)->handle($user, 'pcm', 'core.panels.settings.title', 'Settings for everybody'))
        ->toThrow(InvalidTranslation::class)
        ->and(fn () => app(SaveTranslation::class)->handle($user, 'pcm', 'core.panels.settings.title', ':module :extra settings'))
        ->toThrow(InvalidTranslation::class)
        ->and(fn () => app(SaveTranslation::class)->handle($user, 'pcm', 'core.no.such_key', 'Hello'))
        ->toThrow(InvalidTranslation::class);

    app(SaveTranslation::class)->handle($user, 'pcm', 'core.panels.settings.title', ':module settings dem');
    expect(__('core.panels.settings.title', ['module' => 'Core'], 'pcm'))->toBe('Core settings dem');
});

it('refuses an import with a bad row and saves nothing', function () {
    $user = $this->staff(['core.translations.manage']);
    $csv = "key,locale,value,status\n"
        ."core.panels.nav.system,ig,Usoro,reviewed\n"
        ."core.panels.settings.title,ig,Ntọala,draft\n";

    try {
        app(ImportTranslations::class)->handle($user, $csv);
        $this->fail('The import should have failed.');
    } catch (ImportFailed $e) {
        expect($e->errors)->toHaveCount(1)->and($e->errors[0])->toContain('Row 3');
    }

    expect(DB::table('translations')->count())->toBe(0);
});

it('refuses an import of a key that is not in English', function () {
    $user = $this->staff(['core.translations.manage']);

    expect(fn () => app(ImportTranslations::class)->handle($user, "key,locale,value,status\ncore.made_up,ig,Hello,draft\n"))
        ->toThrow(ImportFailed::class);
});

it('exports and imports the same CSV with no change', function () {
    $user = $this->staff(['core.translations.manage']);
    app(SaveTranslation::class)->handle($user, 'pcm', 'core.panels.settings.title', ":module settings, \"quoted\",\nand a new line", 'reviewed');

    $csv = app(ExportTranslations::class)->handle(['pcm', 'yo']);
    expect($csv)->toStartWith("key,locale,value,status\n")
        ->toContain('core.panels.nav.system,pcm,,missing');

    $result = app(ImportTranslations::class)->handle($user, $csv);
    expect($result['saved'])->toBe(0)
        ->and(app(ExportTranslations::class)->handle(['pcm', 'yo']))->toBe($csv);

    // Edited by a translator, then imported: the new line is saved.
    $edited = str_replace('core.panels.nav.system,pcm,,missing', 'core.panels.nav.system,pcm,Sistem,draft', $csv);
    expect(app(ImportTranslations::class)->handle($user, $edited)['saved'])->toBe(1)
        ->and(__('core.panels.nav.system', [], 'pcm'))->toBe('Sistem')
        ->and(__('core.panels.settings.title', ['module' => 'Core'], 'pcm'))->toBe("Core settings, \"quoted\",\nand a new line");
});

it('edits wording on the translations page', function () {
    $this->asStaff(['core.translations.manage']);

    Livewire::test(TranslationsPage::class)
        ->filterTable('locale', 'ha')
        ->searchTable('core.panels.nav.system')
        ->assertCanSeeTableRecords(['core.panels.nav.system'])
        ->callAction(TestAction::make('edit')->table('core.panels.nav.system'), data: ['value' => 'Tsari', 'status' => 'draft'])
        ->assertHasNoActionErrors();

    expect(__('core.panels.nav.system', [], 'ha'))->toBe('Tsari');
});

it('needs core.translations.manage for the translations page', function () {
    $this->asStaff(['core.settings.manage']);

    $this->get('/admin/translations')->assertForbidden();
});

it('marks the translations page with its help key', function () {
    $this->asStaff(['core.translations.manage']);

    $this->get('/admin/translations')->assertOk()->assertSee('data-help="core.admin.translations"', false);
});
