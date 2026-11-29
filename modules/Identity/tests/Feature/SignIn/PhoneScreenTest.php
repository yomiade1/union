<?php

declare(strict_types=1);

use Modules\Identity\Models\SignInCode;

it('shows the phone number screen', function () {
    $this->get('/sign-in')
        ->assertOk()
        ->assertSee("What's your phone number?")
        ->assertSee("We'll text you a 6-digit code to check it's you.")
        ->assertSee('<label for="phone">Phone number</label>', false)
        ->assertSee('Like 0803 412 7756')
        ->assertSee('<span class="pre" aria-hidden="true">+234</span>', false)
        ->assertSee('type="tel"', false)
        ->assertSee('inputmode="tel"', false)
        ->assertSee('autocomplete="tel-national"', false)
        ->assertSee('We will never ask for your bank PIN, card PIN or password.')
        ->assertSee('Send code')
        ->assertSee('Step 1 of 3')
        ->assertSee('data-help="identity.sign_in.phone"', false);
});

it('shows the summary and the field error for an empty number', function () {
    $this->from('/sign-in')->post('/sign-in', ['phone' => ''])
        ->assertRedirect('/sign-in')
        ->assertSessionHasErrors(['phone' => 'Enter your phone number']);

    $this->followingRedirects()->from('/sign-in')->post('/sign-in', ['phone' => ''])
        ->assertSee('data-error-summary', false)
        ->assertSee('<a href="#phone">Enter your phone number</a>', false)
        ->assertSee('<p class="err" id="phone-e">', false)
        ->assertSee('aria-describedby="phone-h phone-e"', false)
        ->assertSee('aria-invalid="true"', false);
});

it('asks for the right format for a short number', function () {
    $this->from('/sign-in')->post('/sign-in', ['phone' => '0803'])
        ->assertSessionHasErrors(['phone' => 'Enter a phone number like 0803 412 7756']);

    $this->followingRedirects()->from('/sign-in')->post('/sign-in', ['phone' => '0803'])->assertSee('value="0803"', false);
    expect($this->fakeSms()->sent())->toBe([]);
});

it('sends one text message and goes to the code screen', function () {
    $this->post('/sign-in', ['phone' => '0803 412 7756'])
        ->assertRedirect('/sign-in/code')
        ->assertSessionHas('identity.sign_in.phone', '+2348034127756');

    expect($this->fakeSms()->sent())->toHaveCount(1)
        ->and($this->fakeSms()->sent()[0]->to)->toBe('+2348034127756')
        ->and(SignInCode::query()->count())->toBe(1);
});

it('shows the message when a code was sent too recently', function () {
    $this->post('/sign-in', ['phone' => '0803 412 7756'])->assertRedirect('/sign-in/code');

    $this->from('/sign-in')->post('/sign-in', ['phone' => '0803 412 7756'])
        ->assertRedirect('/sign-in')
        ->assertSessionHasErrors(['phone' => 'Wait 60 seconds, then ask for a new code.']);

    expect($this->fakeSms()->sent())->toHaveCount(1);
});

it('refuses a landline with its own message', function () {
    $this->from('/sign-in')->post('/sign-in', ['phone' => '0201 234 5678'])
        ->assertSessionHasErrors(['phone' => 'Enter a mobile number. We cannot send a code to a landline.']);
});

it('sends a signed-in member to the app', function () {
    $this->actingAs($this->member())->get('/sign-in')->assertRedirect('/app');
});

it('works as a plain form post with no JavaScript', function () {
    $html = $this->get('/sign-in')->getContent();

    expect($html)->toContain('<form method="post" action="'.url('/sign-in').'"')
        ->toContain('name="_token"')
        ->toContain('type="submit"')
        ->and(preg_match('/<button[^>]*type="submit"[^>]*form="phone-form"/', (string) $html))->toBe(1);
});
