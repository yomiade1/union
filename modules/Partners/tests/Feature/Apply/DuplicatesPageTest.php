<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Partners\Enums\PartnerFlag;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerAccessRequest;
use Modules\Partners\Support\ApplySession;
use Tests\Concerns\PartnerApplications;

uses(PartnerApplications::class);

beforeEach(function () {
    Notification::fake();
    $this->readyForPartnerApplications();
});

/**
 * An existing partner in Lagos named like the application, with another contact phone.
 */
function existingPharmacy(): Partner
{
    return test()->partner([
        'trading_name' => 'Green Cross Pharmacy',
        'contact_email' => 'owner@greencross.example',
        'contact_phone_e164' => '+2348066009999',
        'contact_phone_hash' => PhoneNumber::fromE164('+2348066009999')->hash(),
    ], 'live');
}

it('sends a likely match to the check page, which shows the trading name and state only', function () {
    $existing = existingPharmacy();

    $this->post('/partners/apply', $this->partnerApplication())->assertRedirect('/partners/apply/check');

    expect(Partner::query()->count())->toBe(1)
        ->and(User::query()->count())->toBe(0)
        ->and(session(ApplySession::KEY))->not->toHaveKey('password')
        ->and(json_encode(session(ApplySession::KEY)))->not->toContain('pharmacy-2026-ok');

    $this->get('/partners/apply/check')->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('data-help="partners.apply.duplicates"', false)
        ->assertSee('Is your business already on')
        ->assertSee('We found a business that looks like yours.')
        ->assertSee('Green Cross Pharmacy')
        ->assertSee('Lagos')
        ->assertSee('value="'.$existing->ulid.'"', false)
        ->assertSee("Join your team's account")
        ->assertSee("We'll ask the account owner to add you.")
        ->assertSee('This is a different business')
        ->assertDontSee('owner@greencross.example')
        ->assertDontSee('0806 600 9999')
        ->assertDontSee('>Live<', false);
});

it('sends someone with no application data back to the form', function () {
    $this->get('/partners/apply/check')->assertRedirect('/partners/apply');
    $this->post('/partners/apply/join', ['partner' => 'x'])->assertRedirect('/partners/apply');
    $this->post('/partners/apply/different')->assertRedirect('/partners/apply');
});

it('refuses a partner that was not offered', function () {
    existingPharmacy();
    $other = $this->partner(['trading_name' => 'Mama Put Kitchen']);
    $this->post('/partners/apply', $this->partnerApplication());

    $this->from('/partners/apply/check')->post('/partners/apply/join', ['partner' => $other->ulid])
        ->assertRedirect('/partners/apply/check')
        ->assertSessionHasErrors(['partner' => 'Choose the business you work for']);

    expect(PartnerAccessRequest::query()->count())->toBe(0);
});

it('makes the partner with flags and signs in for a different business', function () {
    $existing = existingPharmacy();
    $this->post('/partners/apply', $this->partnerApplication());

    $this->post('/partners/apply/different')->assertRedirect('/partners/confirm');

    $partner = Partner::query()->where('trading_name', 'GreenCross Pharmacy')->sole();
    $flag = collect($partner->flags)->firstWhere('flag', PartnerFlag::DuplicateName->value);
    expect($partner->hasFlag(PartnerFlag::DuplicateName))->toBeTrue()
        ->and($partner->hasFlag(PartnerFlag::DuplicatePhone))->toBeFalse()
        ->and($flag['detail']['partners'])->toBe([$existing->ulid])
        ->and($flag['detail']['score'])->toBeFloat()
        ->and(auth()->user()?->email)->toBe('ngozi@greencross.example')
        ->and(session(ApplySession::KEY))->toBeNull();
});

it('flags a shared contact phone', function () {
    $existing = $this->partner(['trading_name' => 'Ade Stores', 'state' => 'KN', 'contact_phone_e164' => '+2348034127756', 'contact_phone_hash' => PhoneNumber::parse('08034127756')->hash()]);
    $this->post('/partners/apply', $this->partnerApplication())->assertRedirect('/partners/apply/check');

    $this->post('/partners/apply/different')->assertRedirect('/partners/confirm');

    $partner = Partner::query()->where('trading_name', 'GreenCross Pharmacy')->sole();
    expect($partner->hasFlag(PartnerFlag::DuplicatePhone))->toBeTrue()
        ->and($partner->hasFlag(PartnerFlag::DuplicateName))->toBeFalse()
        ->and(collect($partner->flags)->firstWhere('flag', 'duplicate_phone')['detail']['partners'])->toBe([$existing->ulid]);
});

it('asks to join, makes no account and forgets the application', function () {
    $existing = existingPharmacy();
    $this->post('/partners/apply', $this->partnerApplication());

    $this->post('/partners/apply/join', ['partner' => $existing->ulid])->assertRedirect('/partners/apply/asked');

    $request = PartnerAccessRequest::query()->sole();
    expect($request->partner_id)->toBe($existing->id)
        ->and($request->name)->toBe('Ngozi Okafor')
        ->and($request->email)->toBe('ngozi@greencross.example')
        ->and(User::query()->count())->toBe(0)
        ->and(Partner::query()->count())->toBe(1)
        ->and(auth()->check())->toBeFalse()
        ->and(session(ApplySession::KEY))->toBeNull();

    $this->get('/partners/apply/check')->assertRedirect('/partners/apply');
});

it('says who was asked', function () {
    $existing = existingPharmacy();
    $this->post('/partners/apply', $this->partnerApplication());
    $this->post('/partners/apply/join', ['partner' => $existing->ulid]);

    $this->get('/partners/apply/asked')->assertOk()
        ->assertSee('<h1', false)
        ->assertSee("We've asked the account owner")
        ->assertSee("We've asked the owner of Green Cross Pharmacy to add you. We'll email you when they answer.");
});

it('sends the asked page back to the form when nobody asked', function () {
    $this->get('/partners/apply/asked')->assertRedirect('/partners/apply');
});

it('limits the posts with public-form', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/partners/apply/different')->assertRedirect();
    }
    $this->post('/partners/apply/different')->assertStatus(429);
    $this->post('/partners/apply/join', ['partner' => 'x'])->assertStatus(429);
});

it('names no business when only the phone matched, and still offers to join or carry on', function () {
    $existing = $this->partner(['trading_name' => 'Ade Stores', 'state' => 'KN', 'contact_phone_e164' => '+2348034127756', 'contact_phone_hash' => PhoneNumber::parse('08034127756')->hash()]);
    $this->post('/partners/apply', $this->partnerApplication())->assertRedirect('/partners/apply/check');

    $this->get('/partners/apply/check')->assertOk()
        ->assertSee('This phone is already linked to a business on '.brand('name').". We'll ask its owner.")
        ->assertSee('value="'.$existing->ulid.'"', false)
        ->assertSee("Join your team's account")
        ->assertSee('This is a different business')
        ->assertDontSee('Ade Stores')
        ->assertDontSee('Kano');

    $this->post('/partners/apply/join', ['partner' => $existing->ulid])->assertRedirect('/partners/apply/asked');
    $this->get('/partners/apply/asked')->assertOk()
        ->assertSee("We've asked the owner of that business to add you. We'll email you when they answer.")
        ->assertDontSee('Ade Stores');
});
