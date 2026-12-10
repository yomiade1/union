<?php

declare(strict_types=1);

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\ChangePartnerUser;
use Modules\Partners\Actions\RemovePartnerUser;
use Modules\Partners\Enums\PartnerUserStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Notifications\PartnerOwnerAdded;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PartnerRoles;

beforeEach(function () {
    Notification::fake();
});

function teamRow(Partner $partner, User $user): PartnerUser
{
    return PartnerUser::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->where('user_id', $user->id)->sole();
}

it('changes a role and shops', function () {
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);
    $cashier = $this->partnerUser($partner, PartnerRoles::CASHIER);
    $shop = PartnerLocation::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();

    app(ChangePartnerUser::class)->handle($owner, teamRow($partner, $cashier), PartnerRoles::find(PartnerRoles::MANAGER), false, [$shop->id]);

    $row = teamRow($partner, $cashier);
    expect($row->role->name)->toBe(PartnerRoles::MANAGER)
        ->and($row->all_locations)->toBeFalse()
        ->and($row->locations->pluck('id')->all())->toBe([$shop->id]);
    $entry = AuditEntry::query()->where('action', 'partners.team.changed')->sole();
    expect($entry->meta)->toMatchArray(['user' => $cashier->ulid, 'role' => PartnerRoles::MANAGER, 'count' => 1]);
});

it('refuses a change of one\'s own role', function () {
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);
    $this->partnerUser($partner);

    expect(fn () => app(ChangePartnerUser::class)->handle($owner, teamRow($partner, $owner), PartnerRoles::find(PartnerRoles::MANAGER), null))
        ->toThrow(ValidationException::class, 'You cannot change your own role.');
});

it('keeps the last owner', function () {
    $partner = $this->livePartner();
    $owner = $this->partnerUser($partner);
    $second = $this->asPartnerUser($partner);

    app(ChangePartnerUser::class)->handle($second, teamRow($partner, $owner), PartnerRoles::find(PartnerRoles::MANAGER), null);

    // $second is now the last owner: a manager cannot remove them, and nobody can demote them.
    expect(fn () => app(RemovePartnerUser::class)->handle($second, teamRow($partner, $second)))->toThrow(ValidationException::class);
    $third = $this->partnerUser($partner);
    app(RemovePartnerUser::class)->handle($third, teamRow($partner, $second));
    expect(fn () => app(RemovePartnerUser::class)->handle($this->partnerUser($partner, PartnerRoles::MANAGER), teamRow($partner, $third)))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class)
        ->and(ChangePartnerUser::ownersLeft($partner, PartnerRoles::find(PartnerRoles::OWNER)))->toBe(1);
});

it('emails the other owners and the contact email about a new owner', function () {
    $partner = $this->livePartner(['contact_email' => 'shop@example.com']);
    $other = $this->partnerUser($partner);
    $owner = $this->asPartnerUser($partner);
    $manager = $this->partnerUser($partner, PartnerRoles::MANAGER);

    app(ChangePartnerUser::class)->handle($owner, teamRow($partner, $manager), PartnerRoles::find(PartnerRoles::OWNER), null);

    Notification::assertSentTo([$other, $owner], PartnerOwnerAdded::class);
    Notification::assertNotSentTo($manager, PartnerOwnerAdded::class);
    Notification::assertSentTo(new AnonymousNotifiable, PartnerOwnerAdded::class,
        fn (PartnerOwnerAdded $n, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'shop@example.com');
});

it('refuses a role whose permissions the actor does not hold', function () {
    $partner = $this->livePartner();
    $this->partnerUser($partner);
    $manager = $this->partnerUser($partner, PartnerRoles::MANAGER);
    PartnerRoles::find(PartnerRoles::MANAGER)->givePermissionTo('partners.team.manage');
    PartnerAccess::forget($manager);
    $cashier = $this->partnerUser($partner, PartnerRoles::CASHIER);

    expect(fn () => app(ChangePartnerUser::class)->handle($manager, teamRow($partner, $cashier), PartnerRoles::find(PartnerRoles::OWNER), null))
        ->toThrow(ValidationException::class, 'You can only give a role whose permissions you hold.');
});

it('removes a person, who can no longer enter', function () {
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);
    $cashier = $this->partnerUser($partner, PartnerRoles::CASHIER);

    app(RemovePartnerUser::class)->handle($owner, teamRow($partner, $cashier));

    PartnerAccess::forget($cashier);
    expect(teamRow($partner, $cashier)->status)->toBe(PartnerUserStatus::Removed)
        ->and(PartnerAccess::canEnter($cashier, $partner))->toBeFalse()
        ->and(AuditEntry::query()->where('action', 'partners.team.removed')->sole()->meta['user'])->toBe($cashier->ulid);
});
