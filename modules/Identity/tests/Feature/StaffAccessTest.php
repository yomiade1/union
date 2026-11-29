<?php

declare(strict_types=1);

use Modules\Identity\Models\User;

it('sends guests to the sign-in page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('refuses members', function () {
    $this->artisan('permissions:sync');
    $member = User::factory()->member()->withMfa()->create();
    $member->givePermissionTo('core.admin.access');

    $this->actingAs($member)->get('/admin')->assertForbidden();
});

it('refuses staff without admin access', function () {
    $this->actingAs($this->staff([]))->get('/admin')->assertForbidden();
});

it('refuses suspended staff', function () {
    $this->actingAs($this->staff(['core.admin.access'], ['status' => 'suspended']))->get('/admin')->assertForbidden();
});

it('lets active staff with admin access in', function () {
    $this->actingAs($this->staff(['core.admin.access']))->get('/admin')->assertOk();
});
