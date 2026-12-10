<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Models\User;
use Modules\Partners\Actions\InvitePartnerUser;
use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Panels\Partner\Pages\Team;
use Modules\Partners\Support\PartnerRoles;

beforeEach(function () {
    Notification::fake();
});

it('stores the shops chosen in the invite', function () {
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);
    $yaba = PartnerLocation::factory()->create(['partner_id' => $partner->id, 'name' => 'Ade Yaba', 'state' => 'LA']);

    Livewire::test(Team::class)
        ->callAction('invite', data: [
            'name' => 'Bola Cashier', 'email' => 'bola@example.com', 'role' => PartnerRoles::find(PartnerRoles::CASHIER)->id,
            'all_locations' => false, 'locations' => [(string) $yaba->id],
        ])
        ->assertHasNoActionErrors();

    $row = PartnerUser::query()->where('user_id', User::query()->where('email', 'bola@example.com')->value('id'))->sole();
    expect($row->all_locations)->toBeFalse()
        ->and($row->locations->pluck('id')->all())->toBe([$yaba->id])
        ->and($row->invited_by_user_id)->toBe($owner->id);
});

it('refuses another partner\'s location', function () {
    $partner = $this->livePartner();
    $other = $this->livePartner();
    $owner = $this->asPartnerUser($partner);
    $theirs = PartnerLocation::query()->withoutGlobalScopes()->where('partner_id', $other->id)->value('id');

    expect(fn () => app(InvitePartnerUser::class)->handle($owner, $partner, 'Bola', 'bola@example.com',
        PartnerRoles::find(PartnerRoles::CASHIER), allLocations: false, locationIds: [$theirs]))->toThrow(ValidationException::class)
        ->and(User::query()->where('email', 'bola@example.com')->exists())->toBeFalse();
});

it('stops at the team limit', function () {
    app(UpdateSetting::class)->handle('system', 'partners.team.max', 2);
    $partner = $this->livePartner();
    $owner = $this->asPartnerUser($partner);
    $this->partnerUser($partner, PartnerRoles::CASHIER);

    try {
        app(InvitePartnerUser::class)->handle($owner, $partner, 'Bola', 'bola@example.com', PartnerRoles::find(PartnerRoles::CASHIER));
        $this->fail('The invite should be refused.');
    } catch (ValidationException $e) {
        expect($e->errors()['email'][0])->toBe('Your team is full (2 people).');
    }
});
