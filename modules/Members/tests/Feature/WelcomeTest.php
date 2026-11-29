<?php

declare(strict_types=1);

it('shows the poster, facts, a language select with five languages, both buttons and the help key', function () {
    $response = $this->get('/welcome')->assertOk()
        ->assertSee('data-help="members.welcome"', false)
        ->assertSee('class="poster', false)
        ->assertSee('Union members save more, every day.')
        ->assertSee('Cheaper airtime, medicine, food and transport. Free for members of partner unions.')
        ->assertSee('class="facts', false)
        ->assertSeeInOrder(['Airtime, data and bills for less', 'Deals at shops near you', 'Buy together, pay less'])
        ->assertSee('Choose your language')
        ->assertSee('Change language')
        ->assertSee('x-data="autoSubmit"', false)
        ->assertSee('action="'.url('/locale').'"', false)
        ->assertSee('Get started')
        ->assertSee('I already have an account')
        ->assertSee('href="'.route('identity.sign_in').'"', false)
        ->assertDontSee('class="tabbar', false);

    preg_match('/<select[^>]*name="code"[^>]*>(.*?)<\/select>/s', $response->getContent(), $select);
    expect(substr_count($select[1] ?? '', '<option'))->toBe(5)
        ->and($select[1])->toContain('Yorùbá');
});

it('sets <html lang="yo"> on the next page after choosing Yorùbá with the GET form', function () {
    $this->withHeader('Referer', 'http://localhost/welcome')
        ->get('/locale?code=yo&back=/welcome')
        ->assertRedirect('/welcome')
        ->assertCookie('locale', 'yo');

    $this->withCookie('locale', 'yo')->get('/welcome')->assertOk()->assertSee('<html lang="yo"', false);
});

it('sends a signed-in member to /app', function () {
    $this->asMember();

    $this->get('/welcome')->assertRedirect('/app');
});
