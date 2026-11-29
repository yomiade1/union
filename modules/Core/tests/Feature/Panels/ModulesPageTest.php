<?php

declare(strict_types=1);

use App\Support\Modules\ModuleLoader;
use App\Support\Modules\ModuleRegistry;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\ConnectionResolverInterface;
use Livewire\Livewire;
use Modules\Core\Panels\Admin\Pages\ModulesPage;

it('needs core.modules.manage', function () {
    $this->asStaff(['core.settings.manage']);

    $this->get('/admin/modules')->assertForbidden();
});

it('turns a module off and on again', function () {
    $this->asStaff(['core.modules.manage']);
    $registry = new ModuleRegistry(new ModuleLoader(base_path('tests/Fixtures/modules/valid')), app(ConnectionResolverInterface::class));
    app()->instance(ModuleRegistry::class, $registry);

    Livewire::test(ModulesPage::class)
        ->assertCanSeeTableRecords(['Blog'])
        ->callAction(TestAction::make('disable')->table('Blog'));

    expect($registry->isEnabled('Blog'))->toBeFalse();
    $this->assertDatabaseHas('modules', ['name' => 'Blog', 'enabled' => false]);

    Livewire::test(ModulesPage::class)->callAction(TestAction::make('enable')->table('Blog'));
    expect($registry->isEnabled('Blog'))->toBeTrue();
});

it('cannot turn Core off from the panel', function () {
    $this->asStaff(['core.modules.manage']);

    Livewire::test(ModulesPage::class)
        ->assertActionHidden(TestAction::make('disable')->table('Core'))
        ->call('toggle', 'Core', false)
        ->assertNotified();

    expect(app(ModuleRegistry::class)->isEnabled('Core'))->toBeTrue();
});
