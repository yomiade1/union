<?php

declare(strict_types=1);

use Database\Seeders\RolesSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Identity\Actions\SaveRole;
use Modules\Identity\Enums\RoleContext;
use Modules\Identity\Panels\Admin\Resources\RoleResource\Pages\CreateRole;
use Modules\Identity\Panels\Admin\Resources\RoleResource\Pages\EditRole;
use Modules\Identity\Support\PermissionLabels;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesSeeder::class);
});

it('lists only partner permissions in the matrix of a partner role', function () {
    $this->asStaff(['identity.roles.manage']);

    expect(app(PermissionLabels::class)->allowed(RoleContext::Partner))->toEqualCanonicalizing([
        'partners.portal.access', 'partners.business.manage', 'partners.brands.manage', 'partners.locations.manage',
        'partners.agreements.sign', 'partners.bank.manage', 'partners.team.manage',
        // Deal permissions a partner role may hold (M5 S5.10).
        'offers.deals.manage', 'offers.codes.check', 'offers.redemptions.view', 'offers.redemptions.reverse', 'offers.reviews.reply',
        'offers.enquiries.answer',
    ]);

    Livewire::test(CreateRole::class)
        ->assertSee('Partners')
        ->fillForm(['context' => 'partner'])
        ->assertSee('use the partner portal')
        ->assertDontSee('see the audit log')
        ->assertDontSee('review partner applications')
        ->assertFormFieldHidden('permissions_core');

    $role = Role::findByName('Cashier', 'web');
    Livewire::test(EditRole::class, ['record' => $role->getKey()])
        ->assertFormSet(['context' => 'partner'])
        ->assertFormFieldDisabled('context')
        ->assertDontSee('see the audit log');
});

it('refuses a platform permission in a partner role', function () {
    $user = $this->asStaff(['identity.roles.manage', 'core.audit.view', 'partners.portal.access', 'partners.partners.view']);
    $this->reauthenticated();

    $role = app(SaveRole::class)->handle($user, null, 'Shop viewer', ['partners.portal.access'], RoleContext::Partner);
    expect($role->getAttribute('context'))->toBe('partner');

    expect(fn () => app(SaveRole::class)->handle($user, $role, 'Shop viewer', ['partners.portal.access', 'core.audit.view']))
        ->toThrow(ValidationException::class);
    expect(fn () => app(SaveRole::class)->handle($user, null, 'Sneaky', ['partners.partners.view'], RoleContext::Partner))
        ->toThrow(ValidationException::class);
    expect($role->refresh()->permissions->pluck('name')->all())->toBe(['partners.portal.access']);
});
