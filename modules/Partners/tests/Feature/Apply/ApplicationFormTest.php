<?php

declare(strict_types=1);

use App\Support\Security\Honeypot;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Enums\UserType;
use Modules\Identity\Models\User;
use Modules\Partners\Models\Partner;
use Tests\Concerns\PartnerApplications;

uses(PartnerApplications::class);

beforeEach(function () {
    Notification::fake();
    $this->readyForPartnerApplications();
});

it('shows the fields, labels, hints, help key and sign-in link', function () {
    $this->get('/partners/apply')->assertOk()
        ->assertSee('data-help="partners.apply.form"', false)
        ->assertSee('Offer deals to union members')
        ->assertSee("Reach confirmed workers near your business. It's free to apply and takes about 3 minutes.")
        ->assertSee(['Business name', 'Type of business', 'Main category', 'State', 'Number of shops or branches'])
        ->assertSee(['Your name', 'Your phone number', 'Email address', 'Create a password'])
        ->assertSee("We'll text you a code to check it.")
        ->assertSee("We'll email you a code to check it.")
        ->assertSee('At least 10 characters')
        ->assertSee('<select', false)
        ->assertSee('value="local_business"', false)
        ->assertSee('value="pharmacy"', false)
        ->assertSee('value="LA"', false)
        ->assertSee('inputmode="numeric"', false)
        ->assertSee('autocomplete="new-password"', false)
        ->assertSee('name="website"', false)
        ->assertSee('name="started"', false)
        ->assertSee('Create my account')
        ->assertSee('Already applied?')
        ->assertSee('href="'.url('/partner/login').'"', false);

    expect(file_get_contents(base_path('modules/Partners/resources/views/apply/form.blade.php')))
        ->not->toContain((string) brand('name'));
});

it('is never stored by the browser', function () {
    $this->get('/partners/apply')->assertHeader('Cache-Control', 'no-store, private');
});

it('works as a plain form post', function () {
    $this->post('/partners/apply', $this->partnerApplication())->assertRedirect('/partners/confirm');

    expect(Partner::query()->count())->toBe(1)
        ->and(User::query()->where('type', UserType::Partner)->count())->toBe(1);
});

it('says what to fix for each field', function (array $overrides, string $field, string $message) {
    $this->from('/partners/apply')->post('/partners/apply', $this->partnerApplication($overrides))
        ->assertRedirect('/partners/apply')
        ->assertSessionHasErrors([$field => $message]);

    $this->followingRedirects()->from('/partners/apply')->post('/partners/apply', $this->partnerApplication($overrides))
        ->assertSee('data-error-summary', false)
        ->assertSee('href="#'.$field.'"', false);

    expect(Partner::query()->count())->toBe(0);
})->with([
    'business name' => [['business_name' => ''], 'business_name', 'Enter your business name'],
    'type' => [['type' => ''], 'type', 'Choose the type of business'],
    'unknown type' => [['type' => 'casino'], 'type', 'Choose the type of business'],
    'category' => [['category' => ''], 'category', 'Choose a main category'],
    'state' => [['state' => 'XX'], 'state', 'Choose a state'],
    'locations' => [['locations' => '0'], 'locations', 'Enter how many shops or branches you have, from 1 to 10,000'],
    'contact name' => [['contact_name' => ''], 'contact_name', 'Enter your name'],
    'phone' => [['phone' => ''], 'phone', 'Enter a phone number like 0803 412 7756'],
    'email' => [['email' => 'not-an-email'], 'email', 'Enter an email address like name@example.com'],
    'short password' => [['password' => 'abc123'], 'password', 'Your password needs at least 10 characters'],
    'password without numbers' => [['password' => 'onlyletters-here'], 'password', 'Your password needs letters and numbers'],
]);

it('needs a Nigerian mobile number', function (string $phone, string $message) {
    $this->post('/partners/apply', $this->partnerApplication(['phone' => $phone]))
        ->assertSessionHasErrors(['phone' => $message]);
})->with([
    'landline' => ['0201 234 5678', 'Enter a mobile number. We cannot send a code to a landline.'],
    'foreign' => ['+44 7400 123456', 'Enter a Nigerian mobile number'],
    'nonsense' => ['12', 'Enter a phone number like 0803 412 7756'],
]);

/**
 * Applies and returns the page shown next (M4 close review: a taken email must look like a new one).
 */
function appliedPage(Tests\TestCase $test): string
{
    return (fn (): string => (string) $this->followingRedirects()->post('/partners/apply', $this->partnerApplication())
        ->assertOk()->getContent())->call($test);
}

it('answers a partner email that already has an account exactly like a new one, makes nothing and emails the owner', function () {
    $existing = User::factory()->create(['type' => UserType::Partner, 'email' => 'ngozi@greencross.example']);
    $this->fakeSms();

    $html = appliedPage($this);

    expect(Partner::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(1)
        ->and(auth()->check())->toBeFalse()
        ->and($html)->toContain('Check your email and phone')
        ->toContain('n****@greencross.example')
        ->not->toContain('already')
        ->not->toContain('Sign in instead');
    $this->fakeSms()->assertSentTo('+2348034127756');
    Notification::assertSentOnDemand(Modules\Partners\Notifications\PartnerApplyEmailInUse::class, function ($notice, array $channels, object $notifiable): bool {
        $mail = $notice->toMail($notifiable);

        return $notifiable->routes['mail'] === 'ngozi@greencross.example' && $notice->partnerAccount
            && str_contains(implode(' ', $mail->introLines), 'already have a partner account') && $mail->actionUrl === url('/partner/login');
    });
    Notification::assertNotSentTo($existing, Modules\Identity\Notifications\EmailCodeNotice::class);

    $this->post('/partners/confirm/email', ['code' => '123456'])->assertRedirect('/partners/confirm');
    $this->get('/partners/confirm')->assertSee('That code is not right');
});

it('answers an email another kind of account holds like a new one, with a neutral email, closed accounts too', function (string $kind) {
    match ($kind) {
        'member' => User::factory()->member()->create(['email' => 'NGOZI@greencross.example']),
        'staff' => User::factory()->create(['type' => UserType::Staff, 'email' => 'ngozi@greencross.example']),
        'union' => User::factory()->union()->create(['email' => 'ngozi@greencross.example']),
        'closed staff' => User::factory()->create(['type' => UserType::Staff, 'email' => 'ngozi@greencross.example'])->delete(),
    };

    $html = appliedPage($this);

    expect(Partner::query()->count())->toBe(0)
        ->and($html)->toContain('Check your email and phone')->not->toContain('another kind of account');
    Notification::assertSentOnDemand(Modules\Partners\Notifications\PartnerApplyEmailInUse::class,
        fn ($notice, array $channels, object $notifiable): bool => ! $notice->partnerAccount
            && str_contains(implode(' ', $notice->toMail($notifiable)->introLines), 'cannot be used to apply'));
})->with(['member', 'staff', 'union', 'closed staff']);

it('confirms the phone code on the stand-in page as for a real applicant, and never lets anyone in', function () {
    User::factory()->create(['type' => UserType::Partner, 'email' => 'ngozi@greencross.example']);
    appliedPage($this);
    $sent = $this->fakeSms()->sent();
    preg_match('/your code is (\d+)\./', end($sent)->text, $matches);

    $this->post('/partners/confirm/phone', ['code' => $matches[1]])->assertRedirect('/partners/confirm');
    $this->get('/partners/confirm')->assertOk()->assertSee('Phone confirmed');
    expect(auth()->check())->toBeFalse();
});

it('stores nothing when the honeypot fails', function (array $overrides) {
    $this->post('/partners/apply', $this->partnerApplication($overrides))->assertRedirect('/partners/apply');

    expect(Partner::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(0);
    $this->assertGuest();
    Notification::assertNothingSent();
})->with([
    'honeypot filled' => [['website' => 'https://spam.example']],
    'sent too fast' => fn () => app(Honeypot::class)->fields(now()),
]);

it('answers the sixth post in an hour with 429', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/partners/apply', $this->partnerApplication(['website' => 'x']))->assertRedirect('/partners/apply');
    }

    $this->post('/partners/apply', $this->partnerApplication())->assertStatus(429);
});
