<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\StaffInvited;
use Modules\Identity\Panels\Admin\Resources\StaffResource\Pages\ListStaff;

it('invites someone from the staff list', function () {
    Notification::fake();
    $this->asStaff(['identity.staff.view', 'identity.staff.manage']);

    Livewire::test(ListStaff::class)
        ->callAction('invite', data: ['name' => 'Ngozi Eze', 'email' => 'Ngozi@Example.com', 'reauth_password' => 'password'])
        ->assertHasNoFormErrors();

    $invited = User::query()->where('email', 'ngozi@example.com')->sole();
    expect($invited->status)->toBe(UserStatus::Invited);
    Notification::assertSentTo($invited, StaffInvited::class);
});

it('does not invite without the password', function () {
    Notification::fake();
    $this->asStaff(['identity.staff.view', 'identity.staff.manage']);

    Livewire::test(ListStaff::class)
        ->callAction('invite', data: ['name' => 'Ngozi Eze', 'email' => 'ngozi@example.com', 'reauth_password' => 'wrong']);

    expect(User::query()->where('email', 'ngozi@example.com')->exists())->toBeFalse();
});

it('suspends someone and removes their sessions', function () {
    $this->asStaff(['identity.staff.view', 'identity.staff.manage']);
    $user = $this->staff(['core.admin.access']);
    DB::table('sessions')->insert(['id' => 'session-1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    Livewire::test(ListStaff::class)
        ->assertCanSeeTableRecords([$user])
        ->callAction(TestAction::make('suspend')->table($user));

    expect($user->refresh()->status)->toBe(UserStatus::Suspended)
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse();
});

it('needs identity.staff.view to see the list', function () {
    $this->asStaff(['core.settings.view']);

    $this->get('/admin/staff')->assertForbidden();
});

it('names the invite button for what it does', function () {
    $this->asStaff(['identity.staff.view', 'identity.staff.manage']);

    Livewire::test(ListStaff::class)
        ->assertActionExists('invite', fn (Filament\Actions\Action $action): bool => $action->getModalSubmitAction()?->getLabel() === 'Send invitation');
});
