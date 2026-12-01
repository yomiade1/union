<?php

declare(strict_types=1);

use App\Support\Security\Hasher;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\SaveBankAccount;
use Modules\Partners\Actions\SubmitPartnerForReview;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\UploadBankLetter;
use Modules\Partners\Checks\CheckResult;
use Modules\Partners\Enums\BankAccountStatus;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\BankAccount;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Notifications\BankAccountChanged;
use Modules\Partners\Support\PartnerRoles;

function bankPartner(string $status = 'draft', array $attributes = []): Partner
{
    $partner = test()->partner(['type' => 'group_buy_supplier', 'trading_name' => 'Adebayo Stores', 'legal_name' => 'Adebayo Stores Limited',
        'contact_email' => 'contact@adebayo.example', ...$attributes], $status);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner->refresh();
}

function bankRow(Partner $partner): PartnerRequirement
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'bank_account')->sole();
}

function saveBank(mixed $user, Partner $partner, string $number = '0123456789', string $password = 'password', string $bank = '058'): BankAccount
{
    return app(SaveBankAccount::class)->handle($user, $partner, $bank, $number, $password);
}

beforeEach(function () {
    $this->checks = $this->fakeChecks();
    Notification::fake();
    Storage::fake('local');
});

it('verifies a matching name and passes the task', function () {
    $partner = bankPartner();
    $user = $this->partnerUser($partner);
    $this->checks->respond(CheckType::BankAccount, '0123456789', CheckResult::found(['account_name' => 'ADEBAYO STORES LTD']));

    $account = saveBank($user, $partner);

    expect($account->status)->toBe(BankAccountStatus::Verified)
        ->and($account->name_score)->toBe(100)
        ->and($account->account_name)->toBe('ADEBAYO STORES LTD')
        ->and($account->bank_code)->toBe('058')
        ->and($account->bank_name)->toBe('GTBank')
        ->and($account->verified_at)->not->toBeNull()
        ->and(bankRow($partner)->status)->toBe(RequirementStatus::Passed)
        ->and(bankRow($partner)->check_id)->toBe($account->check_id)
        ->and($partner->bankAccount?->is($account))->toBeTrue();
    expect($this->checks->calls()[0]['input']->bankCode)->toBe('058');
});

it('sends a close name for review', function () {
    $partner = bankPartner();
    $user = $this->partnerUser($partner);
    $this->checks->respond(CheckType::BankAccount, '0123456789', CheckResult::found(['account_name' => 'ADEBAYO STORE AND SUPERMARKET']));

    $account = saveBank($user, $partner);

    expect($account->status)->toBe(BankAccountStatus::Review)
        ->and($account->name_score)->toBeGreaterThanOrEqual(60)->toBeLessThan(85)
        ->and($account->verified_at)->toBeNull()
        ->and(bankRow($partner)->status)->toBe(RequirementStatus::Submitted);
});

it('fails a different name with the note and the letter upload', function () {
    $partner = bankPartner();
    $user = $this->partnerUser($partner);
    $this->checks->respond(CheckType::BankAccount, '0123456789', CheckResult::found(['account_name' => 'CHUKWU MOTORS']));

    $account = saveBank($user, $partner);

    expect($account->status)->toBe(BankAccountStatus::Failed)
        ->and(bankRow($partner)->status)->toBe(RequirementStatus::Failed)
        ->and(bankRow($partner)->note)->toBe('The account name does not match your business name. Check the bank and number, or upload a letter from your bank.')
        ->and($partner->bankAccount)->toBeNull()
        ->and(UploadBankLetter::takesLetter($account))->toBeTrue();
});

it('keeps the account pending with the letter upload when the lookup is down, and the letter sends it for review', function () {
    $partner = bankPartner();
    $user = $this->partnerUser($partner);

    $account = saveBank($user, $partner, '0123456999');

    expect($account->status)->toBe(BankAccountStatus::Pending)
        ->and($account->account_name)->toBeNull()
        ->and(bankRow($partner)->status)->toBe(RequirementStatus::Missing)
        ->and(bankRow($partner)->fallback)->toBeTrue()
        ->and(bankRow($partner)->note)->toBe("We could not check this account automatically. Upload a letter from your bank and we'll check it by hand.");

    $media = app(UploadBankLetter::class)->handle($user, $partner, $this->documentUpload());

    expect($account->refresh()->status)->toBe(BankAccountStatus::Review)
        ->and($account->media_id)->toBe($media->id)
        ->and($media->owner_type)->toBe(BankAccount::class)
        ->and(bankRow($partner)->status)->toBe(RequirementStatus::Submitted);
    expect(fn () => app(UploadBankLetter::class)->handle($user, $partner, $this->documentUpload()))
        ->toThrow(ValidationException::class);
});

it('refuses a letter that is not a PDF, JPG or PNG', function () {
    $partner = bankPartner();
    $user = $this->partnerUser($partner);
    saveBank($user, $partner, '0123456999');

    expect(fn () => app(UploadBankLetter::class)->handle($user, $partner, $this->documentUpload('webp')))
        ->toThrow(Modules\Partners\Exceptions\DocumentRefused::class);
});

it('stores the number encrypted with its hash and last 4 digits', function () {
    $partner = bankPartner();
    $user = $this->partnerUser($partner);

    $account = saveBank($user, $partner, '0123 456-789');
    $raw = DB::table('bank_accounts')->where('id', $account->id)->sole();

    expect($raw->account_no)->not->toContain('0123456789')
        ->and($account->refresh()->account_no)->toBe('0123456789')
        ->and($raw->account_no_hash)->toBe(Hasher::hash('0123456789', 'bank_account_no'))
        ->and($raw->account_no_last4)->toBe('6789')
        ->and($account->toArray())->not->toHaveKeys(['account_no', 'account_no_hash']);
});

it('refuses a number that is not 10 digits', function () {
    $partner = bankPartner();
    $user = $this->partnerUser($partner);

    try {
        saveBank($user, $partner, '12345');
        $this->fail('Expected a refusal.');
    } catch (ValidationException $e) {
        expect($e->errors())->toBe(['number' => ['Enter a 10-digit account number']]);
    }
    expect(BankAccount::query()->count())->toBe(0);
});

it('refuses a bank that is not in the list', function () {
    $partner = bankPartner();
    $user = $this->partnerUser($partner);

    expect(fn () => saveBank($user, $partner, bank: '123'))->toThrow(ValidationException::class);
});

it('replaces the old account so only one is current', function () {
    $partner = bankPartner();
    $user = $this->partnerUser($partner);

    $first = saveBank($user, $partner, '0123456789');
    $second = saveBank($user, $partner, '9876543210', bank: '044');

    expect($first->refresh()->status)->toBe(BankAccountStatus::Replaced)
        ->and($second->status)->toBe(BankAccountStatus::Verified)
        ->and(BankAccount::query()->current()->count())->toBe(1)
        ->and($partner->bankAccount?->is($second))->toBeTrue();

    // The database refuses a second current account for the same owner.
    expect(fn () => DB::transaction(fn () => DB::table('bank_accounts')->where('id', $first->id)->update(['status' => 'pending'])))
        ->toThrow(Illuminate\Database\QueryException::class);
});

it('refuses a wrong password and changes nothing', function () {
    $partner = bankPartner();
    $user = $this->partnerUser($partner);
    $first = saveBank($user, $partner);

    try {
        saveBank($user, $partner, '9876543210', 'not-my-password');
        $this->fail('Expected a refusal.');
    } catch (ValidationException $e) {
        expect($e->errors())->toBe(['password' => ['That password is not right.']]);
    }

    expect($first->refresh()->status)->toBe(BankAccountStatus::Verified)
        ->and(BankAccount::query()->count())->toBe(1)
        ->and($this->checks->calls())->toHaveCount(1);
});

it('refuses a Business manager and allows Partner finance', function () {
    $partner = bankPartner();
    $manager = $this->partnerUser($partner, PartnerRoles::MANAGER);
    $finance = $this->partnerUser($partner, PartnerRoles::FINANCE);

    expect(fn () => saveBank($manager, $partner))->toThrow(AuthorizationException::class);
    expect(saveBank($finance, $partner)->status)->toBe(BankAccountStatus::Verified);
});

it('refuses once submitted or live with the contact message', function (string $status) {
    $partner = bankPartner($status);
    $user = $this->partnerUser($partner);

    try {
        saveBank($user, $partner);
        $this->fail('Expected a refusal.');
    } catch (ValidationException $e) {
        expect($e->errors())->toBe(['account' => ['To change your bank account after going live, contact us.']]);
    }
    expect(BankAccount::query()->count())->toBe(0)
        ->and($this->checks->calls())->toBe([]);
})->with(['submitted', 'live']);

it('emails everyone who can change it and the contact email, with the last 4 digits only', function () {
    $partner = bankPartner();
    $owner = $this->partnerUser($partner);
    $finance = $this->partnerUser($partner, PartnerRoles::FINANCE);
    $manager = $this->partnerUser($partner, PartnerRoles::MANAGER);

    saveBank($finance, $partner, '0123456789');

    Notification::assertSentTo([$owner, $finance], BankAccountChanged::class, function (BankAccountChanged $notice, array $channels) use ($owner): bool {
        $mail = $notice->toMail($owner);
        $text = $mail->subject.' '.implode(' ', $mail->introLines);

        return $channels === ['mail'] && $notice->queue === 'messages'
            && $mail->subject === 'Security: the bank account for Adebayo Stores was changed'
            && str_contains($text, 'The bank account for Adebayo Stores was changed to GTBank ending 6789. If you did not do this, contact us at once.')
            && ! str_contains($text, '0123456789') && ! str_contains($text, '012345');
    });
    Notification::assertNotSentTo($manager, BankAccountChanged::class);
    Notification::assertSentOnDemand(BankAccountChanged::class, fn (BankAccountChanged $n, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'contact@adebayo.example');
});

it('emails the contact once when the contact is also an owner', function () {
    $partner = bankPartner();
    $owner = $this->partnerUser($partner, attributes: ['email' => 'contact@adebayo.example']);

    saveBank($owner, $partner);

    Notification::assertSentTo($owner, BankAccountChanged::class);
    Notification::assertSentOnDemandTimes(BankAccountChanged::class, 0);
});

it('keeps the number out of the audit and the logs', function () {
    Log::spy();
    $partner = bankPartner();
    $user = $this->partnerUser($partner);

    saveBank($user, $partner, '0123456789');

    $entry = AuditEntry::query()->where('action', 'partners.bank_account.saved')->sole();
    expect($entry->meta)->toEqual(['partner' => $partner->ulid, 'status' => 'verified', 'score' => 100, 'last4' => '6789']);
    $all = json_encode(AuditEntry::query()->get()->map->toArray()->all());
    expect($all)->not->toContain('0123456789')->not->toContain('012345678');
    Log::shouldNotHaveReceived('info', [Mockery::any(), Mockery::on(fn ($context): bool => str_contains((string) json_encode($context), '0123456789'))]);
});

it('blocks Send for review while the bank account task is undone, with the real task pages', function () {
    $partner = bankPartner();
    $user = $this->partnerUser($partner);
    PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', '!=', 'bank_account')
        ->update(['status' => RequirementStatus::Passed->value]);

    expect(fn () => app(SubmitPartnerForReview::class)->handle($user, $partner))->toThrow(ValidationException::class);

    saveBank($user, $partner);
    app(SubmitPartnerForReview::class)->handle($user, $partner->refresh());

    expect($partner->refresh()->status->value)->toBe('submitted');
});
