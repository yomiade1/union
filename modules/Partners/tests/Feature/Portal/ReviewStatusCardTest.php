<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Actions\UpdateSetting;
use Modules\Partners\Actions\RejectPartner;
use Modules\Partners\Enums\RejectReason;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerReview;
use Modules\Partners\Panels\Partner\Pages\Home;
use Modules\Partners\Support\PartnerRoles;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2027-01-11 10:00', 'Africa/Lagos'));
    Notification::fake();
    app(UpdateSetting::class)->handle('system', 'partners.review.assignment', 'manual');
});

function homeAs(Partner $partner, string $role = PartnerRoles::OWNER): Illuminate\Testing\TestResponse
{
    $user = test()->partnerUser($partner, $role);
    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('partner'));

    return test()->get(Home::getUrl(panel: 'partner', tenant: $partner));
}

it('shows the due date and what we check while in review', function () {
    app(UpdateSetting::class)->handle('system', 'brand.support_email', 'help@example.org');
    $partner = $this->submittedPartner();

    homeAs($partner)->assertOk()
        ->assertSee("We'll review this by Wednesday 13 Jan.")
        ->assertSee('What we check')
        ->assertSee('Business is real and matches its CAC record')
        ->assertSee('Ask a question')
        ->assertSee('mailto:help@example.org', false);
});

it('shows the reason, the message and when the business can start again after a rejection', function () {
    $partner = $this->submittedPartner();
    $review = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();
    app(RejectPartner::class)->handle($this->staff(['core.admin.access', 'partners.reviews.decide']), $review, RejectReason::Duplicate,
        'Your business already has an account. Ask its owner to add you.');

    homeAs($partner->refresh())->assertOk()
        ->assertSee('We could not accept your application')
        ->assertSee('This business already has an account')
        ->assertSee('Ask its owner to add you.')
        ->assertSee('You can start again on 10 February 2027.')
        ->assertDontSee('wire:click="startAgain"', false);

    $this->travelTo(Carbon::parse('2027-02-11 10:00', 'Africa/Lagos'));
    homeAs($partner)->assertOk()->assertSee('wire:click="startAgain"', false);
});

it('shows the live panel to a live partner', function () {
    homeAs($this->livePartner())->assertOk()
        ->assertSee("You're live! Members can now see your deals.")
        ->assertSee('Show your cashiers how to check codes');
});

it('shows a Cashier the cards without actions', function () {
    $partner = $this->submittedPartner();
    $review = PartnerReview::query()->withoutGlobalScopes()->where('partner_id', $partner->id)->sole();
    app(RejectPartner::class)->handle($this->staff(['core.admin.access', 'partners.reviews.decide']), $review, RejectReason::Other,
        'Some details did not match what we found.');
    $this->travelTo(Carbon::parse('2027-02-11 10:00', 'Africa/Lagos'));

    homeAs($partner->refresh(), PartnerRoles::CASHIER)->assertOk()
        ->assertSee('We could not accept your application')
        ->assertDontSee('wire:click="startAgain"', false);
});
