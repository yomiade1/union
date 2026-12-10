<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Facades\Route;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Identity\Models\User;
use Modules\Messaging\Sms\SmsMessage;
use Modules\Partners\Http\Middleware\LimitPhoneSessions;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerUser;
use Modules\Partners\Panels\Partner\Pages\AgreementPage;
use Modules\Partners\Support\PartnerAccess;
use Modules\Partners\Support\PartnerRoles;
use Modules\Partners\Support\PhoneSignIn;

const CASHIER_PHONE = '0803 412 7756';

/**
 * A cashier at $partner with CASHIER_PHONE for code sign-in, and a stub Check a code route (the real one comes in S5.16).
 */
function phoneCashier(Partner $partner, string $role = PartnerRoles::CASHIER): User
{
    $user = test()->partnerUser($partner, $role, ['email' => null]);
    $phone = PhoneNumber::parse(CASHIER_PHONE);
    PartnerUser::query()->where('user_id', $user->id)->update(['phone_e164' => $phone->e164(), 'phone_hash' => $phone->hash()]);

    return $user;
}

function stubCheckRoute(): void
{
    if (! Route::has(PhoneSignIn::LANDING)) {
        Route::get('/partner/{tenant}/check', fn () => 'Check a code here')
            ->middleware(['web', 'auth', LimitPhoneSessions::class])->name(PhoneSignIn::LANDING);
        Route::getRoutes()->refreshNameLookups();
    }
}

function textedCode(): string
{
    $sent = test()->fakeSms()->sent();
    $last = end($sent);
    expect($last)->toBeInstanceOf(SmsMessage::class);
    preg_match('/your code is (\d+)\./', $last->text, $matches);

    return $matches[1] ?? throw new RuntimeException('No code in the message.');
}

function phoneSignIn(object $test): void
{
    $test->post(route('partners.staff_sign_in.store'), ['phone' => CASHIER_PHONE])->assertRedirect(route('partners.staff_sign_in.code'));
    $test->post(route('partners.staff_sign_in.code.store'), ['code' => textedCode()]);
}

beforeEach(function () {
    $this->fakeSms();
    stubCheckRoute();
});

it('signs an eligible cashier in with a code and lands on Check a code', function () {
    $partner = $this->livePartner();
    $cashier = phoneCashier($partner);

    phoneSignIn($this);

    $this->assertAuthenticatedAs($cashier);
    expect(session(PhoneSignIn::SESSION_KEY))->not->toBeNull();
    $this->get('/partner/'.$partner->ulid)->assertRedirect('/partner/'.$partner->ulid.'/check');
    $this->get('/partner/'.$partner->ulid.'/check')->assertOk()->assertSee('Check a code here');
    expect(AuditEntry::query()->where('action', 'partners.team.phone_sign_in')->sole()->meta['user'])->toBe($cashier->ulid);
});

it('answers the same for an unknown phone and sends nothing', function () {
    $this->post(route('partners.staff_sign_in.store'), ['phone' => '0805 111 2233'])
        ->assertRedirect(route('partners.staff_sign_in.code'));
    $this->followingRedirects()->get(route('partners.staff_sign_in.code'))->assertSee('If this phone belongs to a cashier, we sent a code.');

    expect($this->fakeSms()->sent())->toBe([]);
});

it('sends no code to a role that can do more than check codes', function () {
    phoneCashier($this->livePartner(), PartnerRoles::MANAGER);

    $this->post(route('partners.staff_sign_in.store'), ['phone' => CASHIER_PHONE])->assertRedirect();

    expect($this->fakeSms()->sent())->toBe([]);
});

it('refuses a wrong code', function () {
    phoneCashier($this->livePartner());
    $this->post(route('partners.staff_sign_in.store'), ['phone' => CASHIER_PHONE]);
    $right = textedCode();

    $this->post(route('partners.staff_sign_in.code.store'), ['code' => $right === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('keeps a phone session to the cashier routes', function () {
    $partner = $this->livePartner();
    phoneCashier($partner);
    phoneSignIn($this);

    // A cashier signed in with email may open the agreement page; a phone session may not.
    $this->get(AgreementPage::getUrl(panel: 'partner', tenant: $partner))->assertForbidden();
    $this->get('/partner/'.$partner->ulid.'/team')->assertForbidden();
    $this->get('/partner/'.$partner->ulid.'/brands')->assertForbidden();
    $this->get('/partner/'.$this->livePartner()->ulid.'/check')->assertForbidden();
});

it('lets a cashier signed in with email open the agreement page', function () {
    $partner = $this->livePartner();
    $this->actingAs($this->partnerUser($partner, PartnerRoles::CASHIER));

    $this->get(AgreementPage::getUrl(panel: 'partner', tenant: $partner))->assertOk();
});

it('ends the session when the role can do more', function () {
    $partner = $this->livePartner();
    $cashier = phoneCashier($partner);
    phoneSignIn($this);

    PartnerRoles::find(PartnerRoles::CASHIER)->givePermissionTo('partners.locations.manage');
    PartnerAccess::forget($cashier);

    $this->get('/partner/'.$partner->ulid.'/check')->assertRedirect(route('partners.staff_sign_in'));
    $this->assertGuest();
});

it('limits code requests per address', function () {
    foreach (range(1, 10) as $i) {
        $this->post(route('partners.staff_sign_in.store'), ['phone' => '0805 111 22'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
    }

    $this->post(route('partners.staff_sign_in.store'), ['phone' => CASHIER_PHONE])->assertStatus(429);
});

it('turns off with the setting', function () {
    app(UpdateSetting::class)->handle('system', 'partners.portal.phone_sign_in', false);

    $this->get(route('partners.staff_sign_in'))->assertNotFound();
});
