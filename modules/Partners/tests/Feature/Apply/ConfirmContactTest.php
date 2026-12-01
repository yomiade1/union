<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\EmailCodeNotice;
use Modules\Messaging\Sms\SmsSender;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\PartnerRoles;

beforeEach(function () {
    Notification::fake();
});

/**
 * A partner just applied for: contact phone 0806 600 4321 not confirmed, and its
 * owner signed in with an email that is not confirmed.
 *
 * @return array{0: Partner, 1: User}
 */
function freshApplicant(): array
{
    $partner = test()->partner([
        'trading_name' => 'GreenCross Pharmacy',
        'contact_phone_e164' => '+2348066004321',
        'contact_phone_hash' => App\Support\Phone\PhoneNumber::fromE164('+2348066004321')->hash(),
        'contact_phone_confirmed_at' => null,
    ]);
    $user = test()->partnerUser($partner, PartnerRoles::OWNER, ['email' => 'ngozi@greencross.example', 'email_verified_at' => null]);
    test()->actingAs($user);

    return [$partner, $user];
}

function sentEmailCode(User $user): string
{
    $code = '';
    Notification::assertSentTo($user, EmailCodeNotice::class, function (EmailCodeNotice $notice) use (&$code): bool {
        $code = $notice->code;

        return true;
    });

    return $code;
}

function sentPhoneCode(): string
{
    $sent = test()->fakeSms()->sent();
    preg_match('/your code is (\d+)\./', end($sent)->text, $matches);

    return $matches[1];
}

it('sends both codes on the first visit, once', function () {
    [, $user] = freshApplicant();

    $this->get('/partners/confirm')->assertOk()
        ->assertSee('data-help="partners.apply.confirm"', false)
        ->assertSee('Check your email and phone')
        ->assertSee('We do this once, so we know we can reach you.');
    $this->get('/partners/confirm')->assertOk();

    Notification::assertSentToTimes($user, EmailCodeNotice::class, 1);
    $this->fakeSms()->assertSentCount(1);
    $this->fakeSms()->assertSentTo('+2348066004321');
});

it('shows the email and phone masked', function () {
    freshApplicant();

    $this->get('/partners/confirm')->assertOk()
        ->assertSee('We sent a 6-digit code to n****@greencross.example.')
        ->assertSee('We sent a 6-digit code to 0806****321.')
        ->assertDontSee('ngozi@greencross.example')
        ->assertDontSee('08066004321')
        ->assertDontSee('+2348066004321');
});

it('confirms the email and the phone separately, with a banner for each', function () {
    [$partner, $user] = freshApplicant();
    $this->get('/partners/confirm');

    $this->post('/partners/confirm/email', ['code' => sentEmailCode($user)])->assertRedirect('/partners/confirm');
    expect($user->refresh()->email_verified_at)->not->toBeNull();
    $this->get('/partners/confirm')->assertOk()
        ->assertSee('Email confirmed')
        ->assertDontSee('Phone confirmed')
        ->assertSee('Check phone code');

    $this->post('/partners/confirm/phone', ['code' => sentPhoneCode() === '000000' ? '111111' : '000000'])
        ->assertRedirect('/partners/confirm')
        ->assertSessionHasErrors(['phone_code' => 'That code is not right. Check the text message and try again.']);
    expect($partner->refresh()->contact_phone_confirmed_at)->toBeNull();
});

it('sends the person to their portal home once both are confirmed', function () {
    [$partner, $user] = freshApplicant();
    $this->get('/partners/confirm');

    $this->post('/partners/confirm/phone', ['code' => sentPhoneCode()])->assertRedirect('/partners/confirm');
    expect($partner->refresh()->contact_phone_confirmed_at)->not->toBeNull()
        ->and(AuditEntry::query()->where('action', 'partners.partner.phone_confirmed')->sole()->actor_id)->toBe($user->id);
    $this->get('/partners/confirm')->assertSee('Phone confirmed');

    $this->post('/partners/confirm/email', ['code' => sentEmailCode($user)])
        ->assertRedirect(route('filament.partner.pages.home', ['tenant' => $partner]));
    $this->get('/partners/confirm')->assertRedirect(route('filament.partner.pages.home', ['tenant' => $partner]));
});

it('says so when texts cannot be sent', function () {
    freshApplicant();
    app(UpdateSetting::class)->handle('system', 'messaging.sms.daily_cap', 1);
    app(SmsSender::class)->send('+2348034127799', 'Other');

    $this->get('/partners/confirm')->assertOk()
        ->assertSee('data-error-summary', false)
        ->assertSee('We cannot send codes right now. Try again in a few minutes.');

    $this->post('/partners/confirm/phone/send')->assertRedirect('/partners/confirm')
        ->assertSessionHasErrors(['phone_code' => 'We cannot send codes right now. Try again in a few minutes. If it keeps happening, contact us.']);
});

it('refuses a new email code too soon', function () {
    freshApplicant();
    $this->get('/partners/confirm');

    $this->post('/partners/confirm/email/send')->assertRedirect('/partners/confirm')
        ->assertSessionHasErrors('email_code');
    $this->travel(61)->seconds();
    $this->post('/partners/confirm/email/send')->assertRedirect('/partners/confirm')
        ->assertSessionHas('status', 'We sent a new code to your email.');
});

it('sends a guest to the partner sign-in', function () {
    $this->get('/partners/confirm')->assertRedirect('/partner/login');
    $this->post('/partners/confirm/email', ['code' => '123456'])->assertRedirect('/partner/login');
});

it('refuses a member account', function () {
    $this->actingAs($this->member());

    $this->get('/partners/confirm')->assertForbidden();
    $this->post('/partners/confirm/phone/send')->assertForbidden();
});

it('is never stored by the browser', function () {
    freshApplicant();

    $this->get('/partners/confirm')->assertHeader('Cache-Control', 'no-store, private');
});
