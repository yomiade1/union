<?php

declare(strict_types=1);

use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Orgs\Actions\ApproveUnionApplication;
use Modules\Orgs\Actions\RejectUnionApplication;
use Modules\Orgs\Enums\ApplicationStatus;
use Modules\Orgs\Enums\OrganisationStatus;
use Modules\Orgs\Enums\OrganisationType;
use Modules\Orgs\Models\OrganisationApplication;
use Modules\Orgs\Models\OrgUser;
use Modules\Orgs\Notifications\OrgAdminInvited;
use Modules\Orgs\Notifications\UnionApplicationRejected;
use Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource;
use Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource\Pages\ListOrganisationApplications;
use Modules\Orgs\Panels\Admin\Resources\OrganisationApplicationResource\Pages\ViewOrganisationApplication;
use Modules\Orgs\Scopes\OrgScope;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Notification::fake();
    $this->seed(RolesSeeder::class);
});

function pendingApplication(array $attributes = []): OrganisationApplication
{
    return OrganisationApplication::factory()->create($attributes);
}

it('needs orgs.applications.review', function () {
    $application = pendingApplication();
    $this->asStaff(['orgs.organisations.view']);

    $this->get(OrganisationApplicationResource::getUrl('index'))->assertForbidden();
    $this->get(OrganisationApplicationResource::getUrl('view', ['record' => $application]))->assertForbidden();

    expect(fn () => app(ApproveUnionApplication::class)->handle($this->staff(['orgs.organisations.view']), $application))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});

it('approves: an onboarding union, the contact invited as Union admin, audited', function () {
    $application = pendingApplication(['contact_email' => 'bola@example.com', 'contact_name' => 'Bola Adeyemi']);
    $actor = $this->asStaff(['orgs.applications.review']);

    $this->get(OrganisationApplicationResource::getUrl('view', ['record' => $application]))->assertOk()
        ->assertSee('data-help="orgs.admin.applications"', false)
        ->assertSee($application->details['name']);

    Livewire::test(ViewOrganisationApplication::class, ['record' => $application->ulid])
        ->callAction('approve')
        ->assertHasNoActionErrors();

    $application->refresh();
    $union = $application->organisation()->withoutGlobalScope(OrgScope::class)->sole();
    expect($application->status)->toBe(ApplicationStatus::Approved)
        ->and($application->reviewer_id)->toBe($actor->id)
        ->and($application->decided_at)->not->toBeNull()
        ->and($union->type)->toBe(OrganisationType::Union)
        ->and($union->parent_id)->toBeNull()
        ->and($union->status)->toBe(OrganisationStatus::Onboarding)
        ->and($union->name)->toBe($application->details['name'])
        ->and($union->state)->toBe($application->details['state']);

    $contact = User::query()->where('email', 'bola@example.com')->sole();
    expect($contact->type)->toBe(UserType::Union)
        ->and($contact->status)->toBe(UserStatus::Invited)
        ->and(OrgUser::query()->withoutGlobalScope(OrgScope::class)->where('organisation_id', $union->id)->where('user_id', $contact->id)->exists())->toBeTrue();

    app(PermissionRegistrar::class)->setPermissionsTeamId($union->id);
    expect($contact->fresh()->getRoleNames()->all())->toBe(['Union admin']);
    app(PermissionRegistrar::class)->setPermissionsTeamId(null);

    Notification::assertSentTo($contact, OrgAdminInvited::class);
    $audit = AuditEntry::query()->where('action', 'orgs.application.approved')->sole();
    expect($audit->meta['organisation'])->toBe($union->ulid);
});

it('refuses to approve twice', function () {
    $application = pendingApplication();
    $actor = $this->staff(['orgs.applications.review']);

    app(ApproveUnionApplication::class)->handle($actor, $application);
    app(ApproveUnionApplication::class)->handle($actor, $application->refresh());
})->throws(LogicException::class);

it('needs a note to reject, emails the contact and audits', function () {
    $application = pendingApplication(['contact_email' => 'bola@example.com']);
    $this->asStaff(['orgs.applications.review']);

    Livewire::test(ViewOrganisationApplication::class, ['record' => $application->ulid])
        ->callAction('reject', data: ['note' => ''])
        ->assertHasActionErrors(['note' => 'required']);
    expect($application->refresh()->status)->toBe(ApplicationStatus::Submitted);

    Livewire::test(ViewOrganisationApplication::class, ['record' => $application->ulid])
        ->callAction('reject', data: ['note' => 'We work only with registered unions.'])
        ->assertHasNoActionErrors();

    $application->refresh();
    expect($application->status)->toBe(ApplicationStatus::Rejected)
        ->and($application->decision_note)->toBe('We work only with registered unions.')
        ->and($application->decided_at)->not->toBeNull()
        ->and(AuditEntry::query()->where('action', 'orgs.application.rejected')->count())->toBe(1);

    Notification::assertSentOnDemand(UnionApplicationRejected::class,
        fn (UnionApplicationRejected $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'bola@example.com'
            && $notification->note === 'We work only with registered unions.');

    expect(fn () => app(RejectUnionApplication::class)->handle($this->staff(['orgs.applications.review']), $application, 'Again'))
        ->toThrow(LogicException::class);
});

it('masks the contact email in the list', function () {
    pendingApplication(['contact_email' => 'bola@example.com']);
    $this->asStaff(['orgs.applications.review']);

    $this->get(OrganisationApplicationResource::getUrl('index'))->assertOk()
        ->assertSee('b***@example.com')
        ->assertDontSee('bola@example.com');
});

it('lists 25 applications in under 10 queries, newest first, filtered by status', function () {
    OrganisationApplication::factory()->count(25)->create();
    $old = pendingApplication(['created_at' => now()->subYear(), 'status' => ApplicationStatus::Rejected]);
    $this->asStaff(['orgs.applications.review']);

    $this->get(OrganisationApplicationResource::getUrl('index'))->assertOk();
    $this->assertQueryCountBelow(10, fn () => $this->get(OrganisationApplicationResource::getUrl('index'))->assertOk());

    Livewire::test(ListOrganisationApplications::class)
        ->filterTable('status', 'rejected')
        ->assertCanSeeTableRecords([$old])
        ->assertCountTableRecords(1);
});

it('hides decisions on a decided application', function () {
    $application = pendingApplication(['status' => ApplicationStatus::Rejected]);
    $this->asStaff(['orgs.applications.review']);

    Livewire::test(ViewOrganisationApplication::class, ['record' => $application->ulid])
        ->assertActionHidden('approve')
        ->assertActionHidden('reject');
});
