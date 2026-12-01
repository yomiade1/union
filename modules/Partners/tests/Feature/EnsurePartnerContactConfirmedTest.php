<?php

declare(strict_types=1);

use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PartnerRoles;

function contactHome(Partner $partner): string
{
    return '/partner/'.$partner->ulid;
}

it('sends portal pages to confirm while the email is not confirmed, from any device', function () {
    $partner = $this->partner();
    $user = $this->partnerUser($partner, PartnerRoles::OWNER, ['email_verified_at' => null]);

    $this->actingAs($user)->get(contactHome($partner))->assertRedirect('/partners/confirm');

    $this->flushSession();
    $this->actingAs($user)->get(contactHome($partner))->assertRedirect('/partners/confirm');
});

it('sends portal pages to confirm while the contact phone is not confirmed', function () {
    $partner = $this->partner(['contact_phone_confirmed_at' => null]);
    $user = $this->partnerUser($partner);

    $this->actingAs($user)->get(contactHome($partner))->assertRedirect('/partners/confirm');
});

it('lets a confirmed person through', function () {
    $partner = $this->partner();
    $user = $this->partnerUser($partner);

    $this->actingAs($user)->get(contactHome($partner))->assertOk()->assertSee('Your setup checklist will show here.');
});

it('never holds a cashier back for the contact phone', function () {
    $partner = $this->partner(['contact_phone_confirmed_at' => null]);
    $cashier = $this->partnerUser($partner, PartnerRoles::CASHIER);

    $this->actingAs($cashier)->get(contactHome($partner))->assertOk();
});
