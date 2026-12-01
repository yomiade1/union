<?php

declare(strict_types=1);

use App\Support\Security\Hasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Partners\Actions\CheckTaxNumber;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Checks\CheckResult;
use Modules\Partners\Enums\CheckType;
use Modules\Partners\Enums\RequirementStatus;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerCheck;
use Modules\Partners\Models\PartnerRequirement;
use Modules\Partners\Panels\Partner\Pages\Task;

function tinPartner(array $attributes = []): Partner
{
    $partner = test()->partner(['trading_name' => 'Adebayo Stores', 'legal_name' => 'Adebayo Stores Limited', ...$attributes]);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner;
}

function tinRow(Partner $partner): PartnerRequirement
{
    return PartnerRequirement::query()->where('partner_id', $partner->id)->where('requirement_key', 'tax_number')->sole();
}

beforeEach(function () {
    $this->checks = $this->fakeChecks();
});

it('passes a tax number whose name matches', function () {
    $partner = tinPartner();
    $this->asPartnerUser($partner);
    $this->checks->respond(CheckType::Tin, '123456780001', CheckResult::found(['tax_name' => 'ADEBAYO STORES LTD']));

    Livewire::test(Task::class, ['key' => 'tax_number'])
        ->set('tin', '12345678-0001')->call('checkTin')
        ->assertHasNoErrors()
        ->assertSee('Name matches')
        ->assertSee('1234•••01');

    expect(tinRow($partner)->status)->toBe(RequirementStatus::Passed)
        ->and(PartnerCheck::query()->sole()->name_score)->toBe(100)
        ->and(tinRow($partner)->check_id)->toBe(PartnerCheck::query()->sole()->id);
});

it('sends a close name for review with name_mismatch', function () {
    $partner = tinPartner();
    $user = $this->partnerUser($partner);
    $this->checks->respond(CheckType::Tin, '123456780001', CheckResult::found(['tax_name' => 'ADEBAYO STORE AND SUPERMARKET']));

    $check = app(CheckTaxNumber::class)->handle($user, tinRow($partner), '12345678-0001');

    expect($check->name_score)->toBeGreaterThanOrEqual(60)->toBeLessThan(85)
        ->and(tinRow($partner)->status)->toBe(RequirementStatus::Submitted);
    $flag = collect($partner->refresh()->flags)->firstWhere('flag', 'name_mismatch');
    expect($flag['detail'])->toBe(['check' => $check->ulid, 'score' => $check->name_score]);

    $this->asPartnerUser($partner);
    Livewire::test(Task::class, ['key' => 'tax_number'])->assertSee("Name is close: we'll check it");
});

it('fails a different name with the note and the upload choice', function () {
    $partner = tinPartner();
    $this->asPartnerUser($partner);
    $this->checks->respond(CheckType::Tin, '123456780001', CheckResult::found(['tax_name' => 'CHUKWU MOTORS']));

    Livewire::test(Task::class, ['key' => 'tax_number'])
        ->set('tin', '123456780001')->call('checkTin')
        ->assertSee('Name does not match')
        ->assertSee('The name on this tax number does not match your business name. Check the number, or upload your tax certificate.')
        ->assertSee('Upload your certificate instead');

    expect(tinRow($partner)->status)->toBe(RequirementStatus::Failed)
        ->and(tinRow($partner)->note)->toBe('The name on this tax number does not match your business name. Check the number, or upload your tax certificate.');
});

it('saves the number encrypted with its hash and shows it masked', function () {
    $partner = tinPartner();
    $user = $this->partnerUser($partner);

    app(CheckTaxNumber::class)->handle($user, tinRow($partner), '12345678-0001');

    $raw = DB::table('partners')->where('id', $partner->id)->first(['tin', 'tin_hash']);
    expect($raw->tin)->not->toContain('12345678')
        ->and($partner->refresh()->tin)->toBe('123456780001')
        ->and($raw->tin_hash)->toBe(Hasher::hash('123456780001', 'partner_tin'));

    $this->asPartnerUser($partner);
    $this->get('/partner/'.$partner->ulid.'/tasks/tax_number')->assertOk()
        ->assertSee('1234•••01')
        ->assertDontSee('123456780001');
});

it('refuses a number that is not 8 to 14 digits', function (string $typed) {
    $partner = tinPartner();
    $this->asPartnerUser($partner);

    Livewire::test(Task::class, ['key' => 'tax_number'])
        ->set('tin', $typed)->call('checkTin')
        ->assertHasErrors(['tin'])
        ->assertSee('Enter a tax number of 8 to 14 digits');

    expect($this->checks->calls())->toBe([])
        ->and($partner->refresh()->tin)->toBeNull();
})->with(['', '1234567', '123456789012345', '1234A5678']);

it('needs a legal name first', function () {
    $partner = tinPartner(['legal_name' => null]);
    $user = $this->asPartnerUser($partner);

    $this->get('/partner/'.$partner->ulid.'/tasks/tax_number')->assertOk()
        ->assertSee('Add your legal name first.')
        ->assertSee('href="'.url('/partner/'.$partner->ulid.'/tasks/business_details').'"', false)
        ->assertDontSee('Tax number (TIN)</label>', false);

    expect(fn () => app(CheckTaxNumber::class)->handle($user, tinRow($partner), '123456780001'))
        ->toThrow(ValidationException::class);
    expect($this->checks->calls())->toBe([]);
});

it('shows the form with its hint', function () {
    $partner = tinPartner();
    $this->asPartnerUser($partner);

    $this->get('/partner/'.$partner->ulid.'/tasks/tax_number')->assertOk()
        ->assertSee('Tax number (TIN)')
        ->assertSee('8 to 14 digits, from your tax certificate.')
        ->assertSee('Check');
});

it('keeps the tax number out of the audit and the logs', function () {
    $partner = tinPartner();
    $user = $this->partnerUser($partner);
    $logged = [];
    Illuminate\Support\Facades\Event::listen(Illuminate\Log\Events\MessageLogged::class, function ($event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    app(CheckTaxNumber::class)->handle($user, tinRow($partner), '12345678-0001');

    $entries = AuditEntry::query()->where('subject_id', (string) $partner->id)->get();
    expect($entries)->not->toBeEmpty();
    $updated = $entries->firstWhere('action', 'partners.partner.updated');
    expect($updated->after)->toBe(['tax_number_set' => true]);
    foreach ($entries as $entry) {
        expect(json_encode($entry->toArray()))->not->toContain('12345678');
        foreach ([$entry->before, $entry->after, $entry->meta] as $part) {
            expect(array_filter(array_keys((array) $part), fn ($key) => str_contains((string) $key, 'tin')))->toBe([]);
        }
    }
    foreach ($logged as $line) {
        expect($line)->not->toContain('12345678');
    }
});
