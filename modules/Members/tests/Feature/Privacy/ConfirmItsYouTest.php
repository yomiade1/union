<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Support\MemberReauth;

beforeEach(function () {
    $this->member = $this->asJoinedMember();
    $this->user = $this->member->user()->firstOrFail();
});

function confirmCode(Tests\TestCase $test): string
{
    $sent = (fn () => $this->fakeSms())->call($test)->sent();
    preg_match('/your code is (\d+)\./', (string) end($sent)->text, $matches);

    return $matches[1];
}

it('sends an export without a fresh check to the confirm page with back', function () {
    $this->post('/app/me/data/export')->assertRedirect('/app/me/confirm?back='.urlencode('/app/me/data'));

    $this->get('/app/me/confirm?back=/app/me/data')->assertOk()
        ->assertSee('Check it&#039;s you', false)
        ->assertSee('We&#039;ll text a code to '.phone_display((string) $this->user->phone_e164).'. Enter it to carry on.', false)
        ->assertSee('Send code')
        ->assertSee('name="back" value="/app/me/data"', false)
        ->assertSee('data-help="members.confirm"', false);
});

it('sends a code to the member\'s own phone', function () {
    $this->post('/app/me/confirm/send', ['back' => '/app/me/data'])
        ->assertRedirect('/app/me/confirm?back='.urlencode('/app/me/data'));

    $this->fakeSms()->assertSentTo((string) $this->user->phone_e164, fn ($m) => str_contains($m->text, 'your code is'));
    $this->get('/app/me/confirm?back=/app/me/data')->assertOk()
        ->assertSee('autocomplete="one-time-code"', false)
        ->assertSee('Confirm');
});

it('sets the check with the right code and returns to back', function () {
    $this->post('/app/me/confirm/send', ['back' => '/app/me/data']);

    $this->post('/app/me/confirm', ['code' => '000000', 'back' => '/app/me/data'])->assertSessionHasErrors('code');
    expect(session(MemberReauth::SESSION_KEY))->toBeNull();

    $this->post('/app/me/confirm', ['code' => confirmCode($this), 'back' => '/app/me/data'])->assertRedirect('/app/me/data');
    expect(session(MemberReauth::SESSION_KEY))->toBeInt();
    $this->assertAuthenticatedAs($this->user);
});

it('refuses an outside back', function () {
    $this->get('/app/me/confirm?back=https://evil.example/x')->assertOk()
        ->assertSee('name="back" value="/app/me/data"', false)
        ->assertDontSee('evil.example');

    $this->post('/app/me/confirm/send', ['back' => '//evil.example']);
    $this->post('/app/me/confirm', ['code' => confirmCode($this), 'back' => '//evil.example'])->assertRedirect('/app/me/data');
});

it('runs out after reauth_minutes', function () {
    app(UpdateSetting::class)->handle('system', 'members.reauth_minutes', 5);
    $this->post('/app/me/confirm/send', ['back' => '/app/me/data']);
    $this->post('/app/me/confirm', ['code' => confirmCode($this), 'back' => '/app/me/data']);

    $this->travel(4)->minutes();
    $this->post('/app/me/data/export')->assertRedirect('/app/me/data');

    $this->travel(2)->minutes();
    $this->get('/app/me/data/correct')->assertRedirect('/app/me/confirm?back='.urlencode('/app/me/data/correct'));
});
