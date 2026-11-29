<?php

declare(strict_types=1);

use Modules\Identity\Models\User;

it('sends staff without an authenticator app to set one up', function () {
    $this->artisan('permissions:sync');
    $user = User::factory()->create();
    $user->givePermissionTo('core.admin.access');

    $setUp = route('filament.admin.auth.multi-factor-authentication.set-up-required');

    $this->actingAs($user)->get('/admin')->assertRedirect($setUp);
    $this->actingAs($user)->get($setUp)->assertOk();
});
