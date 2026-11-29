<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Flags\FeatureFlags;
use Modules\Core\Panels\Admin\Pages\FeatureFlagsPage;
use Modules\Identity\Models\User;

beforeEach(function () {
    app(FeatureFlags::class)->define('core.new_checkout', 'core.flags_test.label');
});

it('lists module flags and turns one on for everyone', function () {
    $this->asStaff(['core.flags.manage']);
    $someone = User::factory()->create();

    expect(Feature::for($someone)->active('core.new_checkout'))->toBeFalse();

    Livewire::test(FeatureFlagsPage::class)
        ->assertCanSeeTableRecords(['core.new_checkout'])
        ->callAction(TestAction::make('change')->table('core.new_checkout'), data: ['mode' => 'on']);

    expect(Feature::for($someone)->active('core.new_checkout'))->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'core.flag.updated')->sole()->after['mode'])->toBe('on');
});

it('turns a flag on for chosen people only', function () {
    $this->asStaff(['core.flags.manage']);
    [$chosen, $other] = User::factory()->count(2)->create();

    Livewire::test(FeatureFlagsPage::class)
        ->callAction(TestAction::make('change')->table('core.new_checkout'), data: ['mode' => 'users', 'users' => [$chosen->id]]);

    expect(Feature::for($chosen)->active('core.new_checkout'))->toBeTrue()
        ->and(Feature::for($other)->active('core.new_checkout'))->toBeFalse();
});

it('needs core.flags.manage', function () {
    $this->asStaff(['core.settings.manage']);

    $this->get('/admin/feature-flags')->assertForbidden();
});
