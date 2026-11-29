<?php

declare(strict_types=1);

use Database\Seeders\RolesSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Actions\AssignRole;
use Modules\Identity\Exceptions\ReauthenticationRequired;
use Modules\Identity\Models\User;
use Modules\Identity\Support\Reauthentication;

beforeEach(function () {
    $this->seed(RolesSeeder::class);
});

function assignAs(User $actor, User $user, array $roles): void
{
    app(Reauthentication::class)->confirm($actor, 'password');
    app(AssignRole::class)->handle($actor, $user, $roles);
}

it('replaces roles and audits the change', function () {
    $owner = User::factory()->withMfa()->create();
    $owner->assignRole('Owner');
    $user = User::factory()->create();

    assignAs($owner, $user, ['Compliance']);

    expect($user->refresh()->can('core.audit.view'))->toBeTrue();
    $entry = AuditEntry::query()->where('action', 'identity.user_roles.updated')->sole();
    expect($entry->after['roles'])->toBe(['Compliance']);
});

it('needs a recent password check', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Owner');

    app(AssignRole::class)->handle($owner, User::factory()->create(), ['Finance']);
})->throws(ReauthenticationRequired::class);

it('cannot give a role with more than the actor has', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');

    assignAs($admin, User::factory()->create(), ['Owner']);
})->throws(AuthorizationException::class);

it('keeps the last owner', function () {
    $owner = User::factory()->create();
    $owner->assignRole('Owner');

    assignAs($owner, $owner, ['Admin']);
})->throws(AuthorizationException::class);
