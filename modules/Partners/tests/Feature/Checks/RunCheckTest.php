<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\RunCheck;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Checks\CheckResult;
use Modules\Partners\Checks\CheckStatus;
use Modules\Partners\Enums\CacType;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerCheck;
use Modules\Partners\Support\PartnerRoles;

beforeEach(function () {
    $this->checks = $this->fakeChecks();
    $this->owned = $this->partner(['legal_name' => 'Adebayo Stores Limited', 'trading_name' => 'Adebayo Stores']);
    $this->owner = $this->partnerUser($this->owned);
});

function runCheck(mixed $actor, Partner $partner, CheckType $type, CheckInput $input): PartnerCheck
{
    return app(RunCheck::class)->handle($actor, $partner, $type, $input);
}

it('stores a found result encrypted, with the name score and the cost', function () {
    app(UpdateSetting::class)->handle('system', 'partners.checks.cost_kobo.tin', 5000);

    $check = runCheck($this->owner, $this->owned, CheckType::Tin, new CheckInput('12345678-0001', name: 'Adebayo Stores Ltd'));

    expect($check->status)->toBe(CheckStatus::Found)
        ->and($check->driver)->toBe('fake')
        ->and($check->type)->toBe(CheckType::Tin)
        ->and($check->result)->toBe(['tax_name' => 'ADEBAYO STORES LTD'])
        ->and($check->name_score)->toBe(100)
        ->and($check->cost_kobo)->toBe(5000)
        ->and($check->requested_by_user_id)->toBe($this->owner->id)
        ->and($check->input_hash)->toHaveLength(64)
        ->and($check->input_hash)->not->toContain('12345678');
    $raw = (string) DB::table('partner_checks')->where('id', $check->id)->value('result');
    expect($raw)->not->toContain('ADEBAYO');
});

it('keeps CAC data and gives it no name score', function () {
    $check = runCheck($this->owner, $this->owned, CheckType::Cac, new CheckInput('RC1234567', cacType: CacType::Rc, name: 'Adebayo Stores'));

    expect($check->status)->toBe(CheckStatus::Found)
        ->and($check->result['legal_name'])->toBe('ADEBAYO STORES LIMITED')
        ->and($check->result['directors'])->toBe([['name' => 'Test Director', 'role' => 'director']])
        ->and($check->name_score)->toBeNull();
});

it('stores not found with its cost, and unavailable with no cost', function () {
    app(UpdateSetting::class)->handle('system', 'partners.checks.cost_kobo.cac', 10000);

    $missing = runCheck($this->owner, $this->owned, CheckType::Cac, new CheckInput('RC1234000', cacType: CacType::Rc));
    $down = runCheck($this->owner, $this->owned, CheckType::Cac, new CheckInput('RC1234999', cacType: CacType::Rc));

    expect($missing->status)->toBe(CheckStatus::NotFound)
        ->and($missing->result)->toBeNull()
        ->and($missing->cost_kobo)->toBe(10000)
        ->and($down->status)->toBe(CheckStatus::Unavailable)
        ->and($down->error)->toBe('timeout')
        ->and($down->cost_kobo)->toBe(0);
});

it('uses an answer set on the fake for a number', function () {
    $this->checks->respond(CheckType::BankAccount, '0123456789', CheckResult::found(['account_name' => 'CHUKWU PHARMACY'], 'ref-1'));

    $check = runCheck($this->owner, $this->owned, CheckType::BankAccount, new CheckInput('0123456789', bankCode: '058'));

    expect($check->result)->toBe(['account_name' => 'CHUKWU PHARMACY'])
        ->and($check->provider_ref)->toBe('ref-1')
        ->and($check->name_score)->toBeLessThan(60);
});

it('stops calling the driver after the daily cap and stores a cap row', function () {
    app(UpdateSetting::class)->handle('system', 'partners.checks.per_partner_per_day', 2);

    runCheck($this->owner, $this->owned, CheckType::Tin, new CheckInput('11111111-0001'));
    runCheck($this->owner, $this->owned, CheckType::Tin, new CheckInput('11111111-0002'));
    $capped = runCheck($this->owner, $this->owned, CheckType::Tin, new CheckInput('11111111-0003'));

    expect($capped->status)->toBe(CheckStatus::Unavailable)
        ->and($capped->error)->toBe('cap')
        ->and($capped->cost_kobo)->toBe(0)
        ->and($this->checks->calls())->toHaveCount(2);

    $other = $this->partner();
    expect(runCheck('system', $other, CheckType::Tin, new CheckInput('11111111-0004'))->status)->toBe(CheckStatus::Found);

    $this->travel(1)->day();
    expect(runCheck($this->owner, $this->owned, CheckType::Tin, new CheckInput('11111111-0005'))->status)->toBe(CheckStatus::Found);
});

it('refuses a Cashier and lets staff with partners.partners.manage and the system run checks', function () {
    $cashier = $this->partnerUser($this->owned, PartnerRoles::CASHIER);
    expect(fn () => runCheck($cashier, $this->owned, CheckType::Tin, new CheckInput('12345678-0001')))->toThrow(AuthorizationException::class);
    expect(fn () => runCheck($this->staff(['core.admin.access', 'partners.partners.view']), $this->owned, CheckType::Tin, new CheckInput('12345678-0001')))
        ->toThrow(AuthorizationException::class);

    $staff = $this->staff(['core.admin.access', 'partners.partners.manage']);
    expect(runCheck($staff, $this->owned, CheckType::Tin, new CheckInput('12345678-0001'))->requested_by_user_id)->toBe($staff->id)
        ->and(runCheck('system', $this->owned, CheckType::Tin, new CheckInput('12345678-0001'))->requested_by_user_id)->toBeNull();
    expect($this->checks->calls())->toHaveCount(2);
});

it('lets Partner finance check a bank account but not a CAC number', function () {
    $finance = $this->partnerUser($this->owned, PartnerRoles::FINANCE);

    expect(runCheck($finance, $this->owned, CheckType::BankAccount, new CheckInput('0123456789', bankCode: '058'))->status)->toBe(CheckStatus::Found);
    expect(fn () => runCheck($finance, $this->owned, CheckType::Cac, new CheckInput('RC1234567', cacType: CacType::Rc)))->toThrow(AuthorizationException::class);
});

it('audits and logs the check with no number or name', function () {
    Log::spy();

    $check = runCheck($this->owner, $this->owned, CheckType::BankAccount, new CheckInput('0123456789', bankCode: '058', name: 'Adebayo Stores'));

    $entry = AuditEntry::query()->where('action', 'partners.check.run')->sole();
    expect($entry->meta)->toEqual(['partner' => $this->owned->ulid, 'check' => $check->ulid, 'type' => 'bank_account', 'driver' => 'fake', 'result' => 'found', 'score' => 100]);
    expect(json_encode([$entry->before, $entry->after, $entry->meta]))->not->toContain('0123456789')->not->toContain('ADEBAYO');

    Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context): bool {
        $flat = json_encode($context);

        return $message === 'partners.check'
            && array_keys($context) === ['driver', 'type', 'status', 'error', 'ms']
            && ! str_contains((string) $flat, '0123456789') && ! str_contains((string) $flat, 'ADEBAYO');
    })->once();
});

it('keeps only found and the score for a NIN', function () {
    $check = runCheck($this->owner, $this->owned, CheckType::Nin, new CheckInput('12345678901', name: 'Adebayo Stores'));

    expect($check->status)->toBe(CheckStatus::Found)
        ->and($check->result)->toBe(['found' => true])
        ->and($check->name_score)->toBe(100);
});

it('keeps checks inside their partner', function () {
    $this->assertCannotSeeAcrossPartners(PartnerCheck::class, fn (Partner $partner): PartnerCheck => runCheck('system', $partner, CheckType::Tin, new CheckInput('22222222-0001')));
});
