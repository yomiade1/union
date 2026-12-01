<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Health\HealthResult;
use Modules\Partners\Actions\SaveBankAccount;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Checks\CheckDriver;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Checks\CheckManager;
use Modules\Partners\Checks\CheckResult;
use Modules\Partners\Enums\BankAccountStatus;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\BankAccount;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\BankAccountPage;
use Modules\Partners\Support\PartnerRoles;

function bankPagePartner(string $status = 'draft'): Partner
{
    $partner = test()->partner(['type' => 'group_buy_supplier', 'trading_name' => 'Adebayo Stores', 'legal_name' => 'Adebayo Stores Limited'], $status);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner->refresh();
}

function bankPageUrl(Partner $partner): string
{
    return '/partner/'.$partner->ulid.'/bank-account';
}

/**
 * A check driver with no bank list (as in production with no provider).
 */
function withoutBanks(): void
{
    $manager = app(CheckManager::class);
    $manager->extend('fake', fn (): CheckDriver => new class implements CheckDriver
    {
        public function name(): string
        {
            return 'none';
        }

        public function supports(CheckType $type): bool
        {
            return false;
        }

        public function check(CheckType $type, CheckInput $input): CheckResult
        {
            return CheckResult::unavailable('not_configured');
        }

        public function banks(): array
        {
            return [];
        }

        public function health(): HealthResult
        {
            return HealthResult::ok('partners.health.checks.fake');
        }
    });
    $manager->forgetDrivers();
}

beforeEach(function () {
    $this->checks = $this->fakeChecks();
    Notification::fake();
    Storage::fake('local');
});

it('shows the bank list from the driver, the help marker and no account yet', function () {
    $partner = bankPagePartner();
    $this->asPartnerUser($partner);

    $this->get(bankPageUrl($partner))->assertOk()
        ->assertSee('Bank account')
        ->assertSee('You have not added a bank account yet.')
        ->assertSee('<select id="bank" name="bank"', false)
        ->assertSee('<option value="058" >GTBank</option>', false)
        ->assertSee('<option value="999" >Test Bank</option>', false)
        ->assertSee('inputmode="numeric"', false)
        ->assertSee('autocomplete="current-password"', false)
        ->assertSee('We ask again because this decides where money goes.')
        ->assertSee('Check and save')
        ->assertDontSee('Bank name')
        ->assertSee('data-help="partners.portal.bank_account"', false);
});

it('saves through the plain form and shows the account by its last 4 digits only', function () {
    $partner = bankPagePartner();
    $this->asPartnerUser($partner);
    $this->checks->respond(CheckType::BankAccount, '0123456789', CheckResult::found(['account_name' => 'ADEBAYO STORES LTD']));

    $this->post(route('filament.partner.partners.bank.store', ['tenant' => $partner->ulid]), [
        'bank' => '058', 'number' => '0123456789', 'password' => 'password',
    ])->assertRedirect(bankPageUrl($partner));

    $this->get(bankPageUrl($partner))->assertOk()
        ->assertSee('GTBank ending 6789')
        ->assertSee('ADEBAYO STORES LTD')
        ->assertSee('Name matches')
        ->assertSee('Change your bank account')
        ->assertDontSee('0123456789');
    expect(PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'bank_account')->sole()->status)
        ->toBe(RequirementStatus::Passed);
});

it('shows refusals on their inputs and never sends the password or number back', function () {
    $partner = bankPagePartner();
    $this->asPartnerUser($partner);

    $this->followingRedirects()->post(route('filament.partner.partners.bank.store', ['tenant' => $partner->ulid]), [
        'bank' => '058', 'number' => '0123456789', 'password' => 'wrong-password-typed',
    ])->assertOk()
        ->assertSee('That password is not right.')
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('<option value="058" selected>GTBank</option>', false)
        ->assertDontSee('wrong-password-typed')
        ->assertDontSee('0123456789');
    expect(BankAccount::query()->count())->toBe(0);
});

it('offers a typed bank name and the letter upload when the driver lists no banks', function () {
    withoutBanks();
    $partner = bankPagePartner();
    $this->asPartnerUser($partner);

    $this->get(bankPageUrl($partner))->assertOk()
        ->assertSee('Bank name')
        ->assertDontSee('<select id="bank"', false);

    $this->post(route('filament.partner.partners.bank.store', ['tenant' => $partner->ulid]), [
        'bank' => '', 'bank_name' => 'Sample Microfinance Bank', 'number' => '0123456789', 'password' => 'password',
    ])->assertRedirect(bankPageUrl($partner));

    $account = BankAccount::query()->sole();
    expect($account->status)->toBe(BankAccountStatus::Pending)
        ->and($account->bank_code)->toBeNull()
        ->and($account->bank_name)->toBe('Sample Microfinance Bank')
        ->and($account->check_id)->toBeNull();

    $this->get(bankPageUrl($partner))->assertOk()
        ->assertSee('Sample Microfinance Bank ending 6789')
        ->assertSee('Upload a letter from your bank')
        ->assertSee('PDF, JPG or PNG')
        ->assertSee('enctype="multipart/form-data"', false);

    $this->post(route('filament.partner.partners.bank.letter', ['tenant' => $partner->ulid]), ['file' => $this->documentUpload()])
        ->assertRedirect(bankPageUrl($partner));

    expect($account->refresh()->status)->toBe(BankAccountStatus::Review);
    $this->get(bankPageUrl($partner))->assertSee('We are checking it')->assertDontSee('Upload letter');
});

it('hides the page from roles without partners.bank.manage', function () {
    $partner = bankPagePartner();
    $this->asPartnerUser($partner, PartnerRoles::MANAGER);

    $this->get(bankPageUrl($partner))->assertForbidden();
    $this->post(route('filament.partner.partners.bank.store', ['tenant' => $partner->ulid]), [
        'bank' => '058', 'number' => '0123456789', 'password' => 'password',
    ])->assertForbidden();
    expect(BankAccount::query()->count())->toBe(0);
});

it('lets Partner finance use the page from the navigation', function () {
    $partner = bankPagePartner();
    $this->asPartnerUser($partner, PartnerRoles::FINANCE);

    $this->get(bankPageUrl($partner))->assertOk()->assertSee('Check and save');
    expect(BankAccountPage::canAccess())->toBeTrue();
});

it('never shows another partner\'s account', function () {
    $other = bankPagePartner();
    app(SaveBankAccount::class)->handle($this->partnerUser($other), $other, '044', '5555554321', 'password');
    $partner = bankPagePartner();
    $this->asPartnerUser($partner);

    $this->get(bankPageUrl($partner))->assertOk()
        ->assertSee('You have not added a bank account yet.')
        ->assertDontSee('ending 4321');
    expect($partner->bankAccount)->toBeNull();
});

it('shows the contact message and no form once the partner is submitted', function () {
    $partner = bankPagePartner('submitted');
    $this->asPartnerUser($partner);

    $this->get(bankPageUrl($partner))->assertOk()
        ->assertSee('To change your bank account after going live, contact us.')
        ->assertDontSee('Check and save');
});

it('links the bank account task on the checklist to the page', function () {
    $partner = bankPagePartner();
    $this->asPartnerUser($partner);

    $this->get('/partner/'.$partner->ulid)->assertOk()->assertSee(bankPageUrl($partner));
});

it('limits password tries per person', function () {
    $partner = bankPagePartner();
    $this->asPartnerUser($partner);
    $url = route('filament.partner.partners.bank.store', ['tenant' => $partner->ulid]);

    foreach (range(1, 5) as $try) {
        $this->post($url, ['bank' => '058', 'number' => '0123456789', 'password' => 'guess-'.$try])->assertRedirect();
    }

    $this->post($url, ['bank' => '058', 'number' => '0123456789', 'password' => 'password'])->assertStatus(429);
    expect(BankAccount::query()->count())->toBe(0);
});

it('sends a person without an authenticator app to set one up instead of saving the bank account', function () {
    $partner = bankPagePartner();
    $user = $this->asPartnerUser($partner);
    $user->forceFill(['app_authentication_secret' => null])->save();

    $this->post(route('filament.partner.partners.bank.store', ['tenant' => $partner->ulid]), [
        'bank' => '058', 'number' => '0123456789', 'password' => 'password',
    ])->assertRedirect(route('filament.partner.auth.multi-factor-authentication.set-up-required'));

    expect(BankAccount::query()->count())->toBe(0);
});

it('shows the name the bank returned only when the account is verified', function () {
    $partner = bankPagePartner();
    $this->asPartnerUser($partner);
    $this->checks->respond(CheckType::BankAccount, '0123456789', CheckResult::found(['account_name' => 'CHIOMA EZE NWANKWO']));

    $this->post(route('filament.partner.partners.bank.store', ['tenant' => $partner->ulid]), [
        'bank' => '058', 'number' => '0123456789', 'password' => 'password',
    ])->assertRedirect(bankPageUrl($partner));

    expect(BankAccount::query()->sole()->status)->not->toBe(BankAccountStatus::Verified);
    $this->get(bankPageUrl($partner))->assertOk()
        ->assertSee('GTBank ending 6789')
        ->assertDontSee('CHIOMA EZE NWANKWO');
});
