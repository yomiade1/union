<?php

declare(strict_types=1);

use Modules\Partners\Models\PartnerLocation;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Support\PartnerRoles;

it('lists people with roles and shops, emails masked', function () {
    $partner = $this->livePartner();
    $owner = $this->partnerUser($partner, attributes: ['name' => 'Ada Owner', 'email' => 'ada.owner@example.com']);
    $shops = collect(['Yaba', 'Surulere', 'Lekki', 'Ajah'])->map(fn (string $n) => PartnerLocation::factory()->create(['partner_id' => $partner->id, 'name' => 'Ade '.$n, 'state' => 'LA']));
    $cashier = $this->partnerUser($partner, PartnerRoles::CASHIER, ['name' => 'Bola Cashier', 'email' => 'bola@example.com']);
    $row = PartnerUser::query()->where('user_id', $cashier->id)->sole();
    $row->forceFill(['all_locations' => false])->save();
    $row->locations()->attach($shops->pluck('id')->all());
    $this->actingAs($owner);

    $this->get('/partner/'.$partner->ulid.'/team')
        ->assertOk()
        ->assertSee('Ada Owner')->assertSee('a********@example.com')->assertDontSee('ada.owner@example.com')
        ->assertSee('Bola Cashier')->assertSee('Cashier')->assertDontSee('bola@example.com')
        ->assertSee('All shops')
        ->assertSee('Ade Ajah, Ade Lekki, Ade Surulere + 1 more')
        ->assertSee('Team requests');
});

it('refuses people without partners.team.manage', function (string $role) {
    $partner = $this->livePartner();
    $this->actingAs($this->partnerUser($partner, $role));

    $this->get('/partner/'.$partner->ulid.'/team')->assertForbidden();
})->with([PartnerRoles::CASHIER, PartnerRoles::MANAGER]);

it('loads the team in a few queries', function () {
    $partner = $this->livePartner();
    $owner = $this->partnerUser($partner);
    foreach (range(1, 8) as $i) {
        $this->partnerUser($partner, PartnerRoles::CASHIER);
    }
    $this->actingAs($owner);
    $this->get('/partner/'.$partner->ulid.'/team')->assertOk();

    $this->assertQueryCountBelow(15, fn () => $this->get('/partner/'.$partner->ulid.'/team')->assertOk());
});
