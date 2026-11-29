<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Models\User;
use Tests\Concerns\SignsInOnDevices;

uses(SignsInOnDevices::class);

function pinHash(): ?string
{
    $hash = DB::table('users')->value('app_pin_hash');

    return is_string($hash) ? $hash : null;
}

it('stores an Argon2id hash of the PIN, never the PIN', function () {
    $this->signInOnDevice();

    $this->post('/app/me/security/pin', ['pin' => '4831', 'confirm' => '4831'])
        ->assertRedirect('/app/me/security')
        ->assertSessionHas('toast', 'Your app PIN is on.');

    $hash = pinHash();
    expect($hash)->toStartWith('$argon2id$')
        ->and(Hash::check('4831', (string) $hash))->toBeTrue()
        ->and(json_encode(DB::table('users')->first()))->not->toContain('4831')
        ->and(DB::table('audit_logs')->get()->toJson())->not->toContain('4831');
});

it('refuses two PINs that do not match', function () {
    $this->signInOnDevice();

    $this->from('/app/me/security/pin')->post('/app/me/security/pin', ['pin' => '4831', 'confirm' => '4832'])
        ->assertRedirect('/app/me/security/pin')
        ->assertSessionHasErrors(['confirm' => 'The two PINs do not match']);
    expect(pinHash())->toBeNull();
});

it('refuses a PIN that is easy to guess or the wrong length', function () {
    $this->signInOnDevice();

    $this->post('/app/me/security/pin', ['pin' => '1234', 'confirm' => '1234'])
        ->assertSessionHasErrors(['pin' => 'Choose a PIN that is harder to guess']);
    $this->post('/app/me/security/pin', ['pin' => '12', 'confirm' => '12'])
        ->assertSessionHasErrors(['pin' => 'Enter 4 to 6 numbers']);
    expect(pinHash())->toBeNull();
});

it('needs the current PIN to change it', function () {
    $this->signInOnDevice();
    $this->post('/app/me/security/pin', ['pin' => '4831', 'confirm' => '4831']);

    $this->post('/app/me/security/pin', ['pin' => '590274', 'confirm' => '590274'])
        ->assertSessionHasErrors(['current' => 'Enter your current PIN']);
    $this->post('/app/me/security/pin', ['current' => '4832', 'pin' => '590274', 'confirm' => '590274'])
        ->assertSessionHasErrors(['current' => 'That PIN is not right. You have 4 tries left.']);
    expect(Hash::check('4831', (string) pinHash()))->toBeTrue();

    $this->post('/app/me/security/pin', ['current' => '4831', 'pin' => '590274', 'confirm' => '590274'])
        ->assertRedirect('/app/me/security')
        ->assertSessionHasNoErrors();
    expect(Hash::check('590274', (string) pinHash()))->toBeTrue();
});

it('needs the current PIN to turn it off', function () {
    $this->signInOnDevice();
    $this->post('/app/me/security/pin', ['pin' => '4831', 'confirm' => '4831']);

    $this->post('/app/me/security/pin/remove', ['off_current' => '1357'])
        ->assertSessionHasErrors(['off_current' => 'That PIN is not right. You have 4 tries left.']);
    expect(pinHash())->not->toBeNull();

    $this->post('/app/me/security/pin/remove', ['off_current' => '4831'])
        ->assertRedirect('/app/me/security')
        ->assertSessionHas('toast', 'Your app PIN is off.');
    expect(pinHash())->toBeNull();
});

it('shows the App PIN row on Security and devices, linking to the PIN screen', function () {
    $this->signInOnDevice();

    $this->get('/app/me/security')->assertOk()
        ->assertSee('App PIN')
        ->assertSee('Ask for a 4-digit PIN when the app opens')
        ->assertSee('href="'.url('/app/me/security/pin').'"', false)
        ->assertSeeText('Off');

    $this->post('/app/me/security/pin', ['pin' => '4831', 'confirm' => '4831']);
    $this->get('/app/me/security')->assertSeeText('On');
});

it('shows the PIN screen with the right fields', function () {
    $this->signInOnDevice();

    $this->get('/app/me/security/pin')->assertOk()
        ->assertSee('data-help="identity.security.pin"', false)
        ->assertSee('New PIN')
        ->assertSee('Type it again')
        ->assertDontSee('Current PIN')
        ->assertDontSee('Turn off app PIN');

    $this->post('/app/me/security/pin', ['pin' => '4831', 'confirm' => '4831']);
    $this->get('/app/me/security/pin')->assertOk()
        ->assertSee('Current PIN')
        ->assertSee('Turn off app PIN')
        ->assertSee('inputmode="numeric"', false)
        ->assertSee('autocomplete="off"', false);
});

it('hides the row and answers 404 when app PINs are turned off', function () {
    app(UpdateSetting::class)->handle('system', 'identity.app_pin_enabled', false);
    $this->signInOnDevice();
    User::query()->sole()->forceFill(['app_pin_hash' => Hash::make('4831')])->save();

    $this->get('/app/me/security')->assertOk()->assertDontSee('App PIN');
    $this->get('/app/me/security/pin')->assertNotFound();
    $this->post('/app/me/security/pin', ['pin' => '4831', 'confirm' => '4831'])->assertNotFound();
    $this->post('/app/me/security/pin/remove', ['off_current' => '4831'])->assertNotFound();
    $this->get('/app/unlock')->assertNotFound();
    $this->post('/app/unlock', ['pin' => '4831'])->assertNotFound();
    $this->post('/app/unlock/forgot')->assertNotFound();
});

it('needs a signed-in member', function () {
    $this->get('/app/me/security/pin')->assertRedirect('/sign-in');
    $this->get('/app/unlock')->assertRedirect('/sign-in');
});
