<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\ApprovePartnerAccess;
use Modules\Partners\Actions\RequestPartnerAccess;
use Modules\Partners\Enums\AccessRequestStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerAccessRequest;
use Modules\Partners\Notifications\PartnerAccessDeclined;
use Modules\Partners\Notifications\PartnerAccessRequested;
use Modules\Partners\Notifications\PartnerUserInvited;
use Modules\Partners\Panels\Partner\Pages\TeamRequests;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PartnerRoles;

beforeEach(function () {
    Notification::fake();
});

function askToJoin(Partner $partner, string $name = 'Tunde Bello', string $email = 'tunde@greencross.example'): PartnerAccessRequest
{
    return app(RequestPartnerAccess::class)->handle($partner, $name, $email);
}

it('tells the owners, with the email masked', function () {
    $partner = $this->partner(['trading_name' => 'GreenCross Pharmacy']);
    $owner = $this->partnerUser($partner);
    $manager = $this->partnerUser($partner, PartnerRoles::MANAGER);
    $elsewhere = $this->partnerUser($this->partner());

    $request = askToJoin($partner, 'Tunde Bello', ' Tunde@GreenCross.example ');

    expect($request->status)->toBe(AccessRequestStatus::Pending)
        ->and($request->email)->toBe('tunde@greencross.example')
        ->and($request->email_hash)->toHaveLength(64);
    Notification::assertSentTo($owner, PartnerAccessRequested::class, function (PartnerAccessRequested $notice, array $channels) use ($owner, $partner): bool {
        $mail = $notice->toMail($owner)->render();

        return $channels === ['mail', 'database']
            && str_contains((string) $mail, 'Tunde Bello')
            && ! str_contains((string) $mail, 'tunde@greencross.example')
            && $notice->toArray($owner)['email'] !== 'tunde@greencross.example'
            && str_contains($notice->url, '/partner/'.$partner->ulid.'/team-requests');
    });
    Notification::assertNotSentTo([$manager, $elsewhere], PartnerAccessRequested::class);
});

it('returns the first request when the same email asks again', function () {
    $partner = $this->partner();
    $this->partnerUser($partner);

    $first = askToJoin($partner);
    $second = askToJoin($partner, 'Tunde B.', 'TUNDE@greencross.example');

    expect($second->id)->toBe($first->id)
        ->and(PartnerAccessRequest::query()->count())->toBe(1);
    Notification::assertSentTimes(PartnerAccessRequested::class, 1);
});

it('lists pending requests with masked emails for an owner', function () {
    $partner = $this->partner();
    $this->asPartnerUser($partner);
    $request = askToJoin($partner);
    $approved = askToJoin($partner, 'Old Hand', 'old@greencross.example');
    $approved->forceFill(['status' => AccessRequestStatus::Approved])->save();

    $this->get(TeamRequests::getUrl(tenant: $partner))->assertOk()
        ->assertSee('Team requests')
        ->assertSee('data-help="partners.portal.team_requests"', false)
        ->assertSee('Tunde Bello')
        ->assertDontSee('tunde@greencross.example')
        ->assertDontSee('Old Hand');

    Livewire::test(TeamRequests::class)->assertCanSeeTableRecords([$request])->assertCanNotSeeTableRecords([$approved]);
    expect(TeamRequests::getNavigationBadge())->toBe('1');
});

it('says when nobody has asked', function () {
    $partner = $this->partner();
    $this->asPartnerUser($partner);

    $this->get(TeamRequests::getUrl(tenant: $partner))->assertOk()->assertSee('No one has asked to join your team.');
});

it('approves with the chosen role and sends the set-password link', function () {
    $partner = $this->partner(['trading_name' => 'GreenCross Pharmacy']);
    $owner = $this->asPartnerUser($partner);
    $request = askToJoin($partner);

    Livewire::test(TeamRequests::class)
        ->callAction(TestAction::make('approve')->table($request), data: ['role' => PartnerRoles::find(PartnerRoles::FINANCE)->id])
        ->assertHasNoActionErrors();

    $user = User::query()->where('email', 'tunde@greencross.example')->sole();
    $request->refresh();
    expect($user->type)->toBe(UserType::Partner)
        ->and($user->status)->toBe(UserStatus::Invited)
        ->and(PartnerAccess::roleOf($user->forceFill(['status' => UserStatus::Active]), $partner)?->name)->toBe(PartnerRoles::FINANCE)
        ->and($request->status)->toBe(AccessRequestStatus::Approved)
        ->and($request->decided_by_user_id)->toBe($owner->id)
        ->and($request->decided_at)->not->toBeNull()
        ->and($request->role_id)->toBe(PartnerRoles::find(PartnerRoles::FINANCE)->id)
        ->and(AuditEntry::query()->where('action', 'partners.access_request.approved')->exists())->toBeTrue();
    Notification::assertSentTo($user, PartnerUserInvited::class, fn (PartnerUserInvited $n): bool => $n->url !== null && str_contains($n->url, 'signature='));
});

it('does not offer Partner owner and defaults to Business manager', function () {
    $partner = $this->partner();
    $this->asPartnerUser($partner);
    $request = askToJoin($partner);

    expect(TeamRequests::roleOptions())->not->toContain(PartnerRoles::OWNER)
        ->toContain(PartnerRoles::MANAGER)
        ->and(TeamRequests::defaultRole())->toBe(PartnerRoles::find(PartnerRoles::MANAGER)->id);

    Livewire::test(TeamRequests::class)
        ->callAction(TestAction::make('approve')->table($request), data: ['role' => PartnerRoles::find(PartnerRoles::OWNER)->id])
        ->assertHasActionErrors(['role']);
    expect($request->refresh()->status)->toBe(AccessRequestStatus::Pending);

    $owner = User::query()->where('type', UserType::Partner)->firstOrFail();
    expect(fn () => app(ApprovePartnerAccess::class)->handle($owner, $request, PartnerRoles::find(PartnerRoles::OWNER)))
        ->toThrow(InvalidArgumentException::class);
});

it('declines and emails the requester', function () {
    $partner = $this->partner(['trading_name' => 'GreenCross Pharmacy']);
    $this->asPartnerUser($partner);
    $request = askToJoin($partner);

    Livewire::test(TeamRequests::class)
        ->callAction(TestAction::make('decline')->table($request), data: ['note' => 'We do not know you.'])
        ->assertHasNoActionErrors();

    expect($request->refresh()->status)->toBe(AccessRequestStatus::Declined)
        ->and($request->note)->toBe('We do not know you.')
        ->and(User::query()->where('email', 'tunde@greencross.example')->exists())->toBeFalse();
    Notification::assertSentTo(new AnonymousNotifiable, PartnerAccessDeclined::class,
        fn (PartnerAccessDeclined $n, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'tunde@greencross.example');
    $entry = AuditEntry::query()->where('action', 'partners.access_request.declined')->sole();
    expect(json_encode([$entry->before, $entry->after, $entry->meta]))->not->toContain('We do not know you.')
        ->not->toContain('tunde@greencross.example');
});

it('shows an expired request without actions and refuses to approve it', function () {
    $partner = $this->partner();
    $owner = $this->asPartnerUser($partner);
    $request = askToJoin($partner);
    $request->forceFill(['created_at' => now()->subDays(15)])->save();

    Livewire::test(TeamRequests::class)
        ->assertCanSeeTableRecords([$request])
        ->assertSee('Expired')
        ->assertActionHidden(TestAction::make('approve')->table($request))
        ->assertActionHidden(TestAction::make('decline')->table($request));
    expect(TeamRequests::getNavigationBadge())->toBeNull();

    expect(fn () => app(ApprovePartnerAccess::class)->handle($owner, $request, PartnerRoles::find(PartnerRoles::MANAGER)))
        ->toThrow(LogicException::class);
});

it('refuses a Business manager', function () {
    $partner = $this->partner();
    $this->asPartnerUser($partner, PartnerRoles::MANAGER);

    $this->get(TeamRequests::getUrl(tenant: $partner))->assertForbidden();
});

it('does not show another partner\'s requests', function () {
    $partner = $this->partner();
    $other = $this->partner(['trading_name' => 'Mama Put Kitchen']);
    $this->asPartnerUser($partner);
    $theirs = askToJoin($other);

    Livewire::test(TeamRequests::class)->assertCanNotSeeTableRecords([$theirs]);
    $this->get(TeamRequests::getUrl(tenant: $other))->assertNotFound();
});

it('keeps requests inside their partner', function () {
    $n = 0;
    $this->assertCannotSeeAcrossPartners(PartnerAccessRequest::class, function (Partner $partner) use (&$n): PartnerAccessRequest {
        $n++;

        return askToJoin($partner, "Person {$n}", "person{$n}@example.test");
    });
});

it('lists requests in a few queries', function () {
    $partner = $this->partner();
    $this->asPartnerUser($partner);
    foreach (range(1, 15) as $i) {
        askToJoin($partner, "Person {$i}", "person{$i}@example.test");
    }
    Livewire::test(TeamRequests::class);

    $this->assertQueryCountBelow(8, function () {
        Livewire::test(TeamRequests::class)->assertSee('Person 15');
    });
});
