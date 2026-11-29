<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Codes\WhatsAppCodeSender;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\SignInCode;
use Modules\Identity\Models\User;

/** Asks for a code on the phone screen and returns it, read from the fake text message. */
function screenCode(string $phone = '0803 412 7756'): string
{
    test()->post('/sign-in', ['phone' => $phone])->assertRedirect('/sign-in/code');
    $sent = test()->fakeSms()->sent();
    preg_match('/your code is (\d+)\./', end($sent)->text, $matches);

    return $matches[1];
}

function otherCode(string $code): string
{
    return $code === '000000' ? '111111' : '000000';
}

it('goes back to the phone screen without a number in the session', function () {
    $this->get('/sign-in/code')->assertRedirect('/sign-in');
});

it('shows where the code went, the change link and the never-call banner', function () {
    screenCode();

    $this->get('/sign-in/code')
        ->assertOk()
        ->assertSee('Enter the code')
        ->assertSee('Sent to 0803 412 7756')
        ->assertSee('href="'.url('/sign-in').'"', false)
        ->assertSee('Change number')
        ->assertSee('We will never call to ask for this code. Do not share it with anyone.')
        ->assertSee('Step 1 of 3')
        ->assertSee('Continue')
        ->assertSee('Send a new code')
        ->assertSee('data-help="identity.sign_in.code"', false);
});

it('has a code input the phone can fill in, sized by the setting', function () {
    screenCode();

    $this->get('/sign-in/code')
        ->assertSee('<label for="code">6-digit code</label>', false)
        ->assertSee('autocomplete="one-time-code"', false)
        ->assertSee('inputmode="numeric"', false)
        ->assertSee('maxlength="6"', false);

    app(UpdateSetting::class)->handle('system', 'identity.code_length', 8);

    $this->get('/sign-in/code')
        ->assertSee('<label for="code">8-digit code</label>', false)
        ->assertSee('maxlength="8"', false);
});

it('signs in with the right code, changes the session id and goes to the app', function () {
    $code = screenCode();
    $before = session()->getId();

    $this->post('/sign-in/code', ['code' => $code])->assertRedirect('/app');

    $user = User::query()->sole();
    expect(auth()->id())->toBe($user->id)
        ->and($user->type)->toBe(UserType::Member)
        ->and(session()->getId())->not->toBe($before)
        ->and(session()->has('identity.sign_in'))->toBeFalse()
        ->and(session('identity.signed_in_at'))->not->toBeNull();
});

it('goes to the intended page after sign-in', function () {
    $code = screenCode();
    session()->put('url.intended', url('/app/me'));

    $this->post('/sign-in/code', ['code' => $code])->assertRedirect(url('/app/me'));
});

it('shows a wrong code in the summary', function () {
    $code = screenCode();

    $this->from('/sign-in/code')->post('/sign-in/code', ['code' => otherCode($code)])
        ->assertRedirect('/sign-in/code')
        ->assertSessionHasErrors(['code' => 'That code is not right. Check the text message and try again.']);

    $this->followingRedirects()->from('/sign-in/code')->post('/sign-in/code', ['code' => otherCode($code)])
        ->assertSee('data-error-summary', false)
        ->assertSee('<a href="#code">That code is not right. Check the text message and try again.</a>', false);
    expect(auth()->check())->toBeFalse();
});

it('asks for the code when it is empty or not numbers', function () {
    screenCode();

    $this->from('/sign-in/code')->post('/sign-in/code', ['code' => ''])
        ->assertSessionHasErrors(['code' => 'Enter the code we sent you']);
    $this->from('/sign-in/code')->post('/sign-in/code', ['code' => '12ab56'])
        ->assertSessionHasErrors(['code' => 'The code is numbers only. Check the text message and try again.']);
});

it('says when the code has expired', function () {
    $code = screenCode();
    $this->travel(11)->minutes();

    $this->from('/sign-in/code')->post('/sign-in/code', ['code' => $code])
        ->assertSessionHasErrors(['code' => 'That code has expired. We can send you a new one.']);
});

it('makes the member wait before a new code', function () {
    screenCode();

    $this->from('/sign-in/code')->post('/sign-in/code/resend')
        ->assertRedirect('/sign-in/code')
        ->assertSessionHasErrors(['code']);

    expect(session('errors')->first('code'))->toMatch('/^Wait \d+ seconds, then ask for a new code\.$/')
        ->and($this->fakeSms()->sent())->toHaveCount(1);
});

it('sends a new code after the wait, and only the new one works', function () {
    $old = screenCode();
    $this->travel(61)->seconds();

    $this->post('/sign-in/code/resend')
        ->assertRedirect('/sign-in/code')
        ->assertSessionHas('toast', 'We sent you a new code.');

    expect($this->fakeSms()->sent())->toHaveCount(2)
        ->and(SignInCode::query()->count())->toBe(2);

    $sent = $this->fakeSms()->sent();
    preg_match('/your code is (\d+)\./', end($sent)->text, $matches);
    if ($matches[1] !== $old) {
        $this->post('/sign-in/code', ['code' => $old])->assertSessionHasErrors(['code']);
    }
    $this->post('/sign-in/code', ['code' => $matches[1]])->assertRedirect('/app');
});

it('hides the WhatsApp link by default', function () {
    screenCode();

    $this->get('/sign-in/code')->assertDontSee('Send by WhatsApp instead');
    $this->from('/sign-in/code')->post('/sign-in/code/whatsapp')->assertSessionHasErrors(['code']);
});

it('shows the WhatsApp link with a sender and the setting on, and sends through it', function () {
    $sender = new class implements WhatsAppCodeSender
    {
        public int $sent = 0;

        public function available(): bool
        {
            return true;
        }

        public function send(string $toE164, string $code, string $locale): bool
        {
            $this->sent++;

            return true;
        }
    };
    app()->instance(WhatsAppCodeSender::class, $sender);
    app(UpdateSetting::class)->handle('system', 'identity.code.whatsapp_enabled', true);
    screenCode();
    $this->travel(61)->seconds();

    $this->get('/sign-in/code')->assertSee('Send by WhatsApp instead');
    $this->post('/sign-in/code/whatsapp')
        ->assertRedirect('/sign-in/code')
        ->assertSessionHas('toast', 'We sent the code to your WhatsApp.');

    expect($sender->sent)->toBe(1);
});

it('refuses a suspended member', function () {
    $member = $this->member(['status' => UserStatus::Suspended]);
    $code = screenCode();

    $this->from('/sign-in/code')->post('/sign-in/code', ['code' => $code])
        ->assertSessionHasErrors(['code' => 'Your account is paused. Contact us to find out why.']);

    expect(auth()->check())->toBeFalse()
        ->and($member->refresh()->status)->toBe(UserStatus::Suspended);
});

it('has copy for every refusal and failure', function () {
    foreach ([...Modules\Identity\Codes\CodeRefusal::cases(), ...Modules\Identity\Codes\CodeFailure::cases()] as $case) {
        expect(trans()->has($case->messageKey(), 'en'))->toBeTrue($case->messageKey());
    }
});
