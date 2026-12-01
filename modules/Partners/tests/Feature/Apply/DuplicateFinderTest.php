<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Modules\Core\Actions\UpdateSetting;
use Modules\Partners\Data\ApplicationData;
use Modules\Partners\Database\Factories\PartnerFactory;
use Modules\Partners\Models\Partner;
use Modules\Partners\Support\DuplicateFinder;
use Modules\Partners\Support\PartnerContext;

function duplicateApplication(string $name = 'GreenCross Pharmacy', string $state = 'LA', string $phone = '0803 412 7756'): ApplicationData
{
    return new ApplicationData(
        businessName: $name,
        type: PartnerFactory::term('partner_type', 'local_business'),
        category: PartnerFactory::term('partner_category', 'pharmacy'),
        state: $state,
        locations: 1,
        contactName: 'Ngozi Okafor',
        phone: PhoneNumber::parse($phone),
        email: 'ngozi@greencross.example',
        passwordHash: 'hashed',
        locale: 'en',
        ip: '127.0.0.1',
    );
}

function phoneOf(string $phone): array
{
    $parsed = PhoneNumber::parse($phone);

    return ['contact_phone_e164' => $parsed->e164(), 'contact_phone_hash' => $parsed->hash()];
}

it('matches the same contact phone in any state', function () {
    $partner = $this->partner(['trading_name' => 'Totally Different Stores', 'state' => 'KN', ...phoneOf('0803 412 7756')]);

    $found = app(DuplicateFinder::class)->find(duplicateApplication());

    expect($found->pluck('id')->all())->toBe([$partner->id])
        ->and($found->first()?->getAttribute(DuplicateFinder::SIGNAL))->toBe(DuplicateFinder::PHONE);
});

it('matches a similar name in the same state only', function () {
    $same = $this->partner(['trading_name' => 'Green Cross Pharmacy', 'state' => 'LA']);
    $this->partner(['trading_name' => 'GreenCross Pharmacy', 'state' => 'OY']);

    $found = app(DuplicateFinder::class)->find(duplicateApplication());

    expect($found->pluck('id')->all())->toBe([$same->id])
        ->and($found->first()?->getAttribute(DuplicateFinder::SIGNAL))->toBe(DuplicateFinder::NAME)
        ->and($found->first()?->getAttribute(DuplicateFinder::SCORE))->toBeGreaterThanOrEqual(0.6);
});

it('leaves out names below the threshold', function () {
    $this->partner(['trading_name' => 'GreenCross Chemists', 'state' => 'LA']);

    expect(app(DuplicateFinder::class)->find(duplicateApplication()))->toBeEmpty();

    app(UpdateSetting::class)->handle('system', 'partners.duplicates.min_similarity', 30);
    expect(app(DuplicateFinder::class)->find(duplicateApplication()))->toHaveCount(1);
});

it('leaves out offboarded and deleted partners', function () {
    $this->partner(['trading_name' => 'GreenCross Pharmacy', ...phoneOf('0803 412 7756')], 'offboarded');
    $this->partner(['trading_name' => 'GreenCross Pharmacy'])->delete();

    expect(app(DuplicateFinder::class)->find(duplicateApplication()))->toBeEmpty();
});

it('returns at most three, phone matches first, then by similarity', function () {
    app(UpdateSetting::class)->handle('system', 'partners.duplicates.min_similarity', 30);
    $exact = $this->partner(['trading_name' => 'GreenCross Pharmacy']);
    $close = $this->partner(['trading_name' => 'Green Cross Pharmacy Ltd']);
    $far = $this->partner(['trading_name' => 'GreenCross Pharmacy and Stores Lekki Branch']);
    $phone = $this->partner(['trading_name' => 'Ade Stores', 'state' => 'KN', ...phoneOf('0803 412 7756')]);

    $found = app(DuplicateFinder::class)->find(duplicateApplication());

    expect($found->pluck('id')->all())->toBe([$phone->id, $exact->id, $close->id])
        ->and($found->pluck('id')->all())->not->toContain($far->id)
        ->and($found->get(1)?->getAttribute(DuplicateFinder::SCORE))->toBeGreaterThan($found->get(2)?->getAttribute(DuplicateFinder::SCORE));
});

it('sees every partner from inside a partner portal request', function () {
    $mine = $this->partner(['trading_name' => 'Mine Stores']);
    $other = $this->partner(['trading_name' => 'GreenCross Pharmacy']);
    app(PartnerContext::class)->partner($mine);

    expect(app(DuplicateFinder::class)->find(duplicateApplication())->pluck('id')->all())->toBe([$other->id]);
    app(PartnerContext::class)->none();
});

it('uses bindings only', function () {
    $this->partner(['trading_name' => "Mama's 100% Pharmacy"]);

    expect(app(DuplicateFinder::class)->find(duplicateApplication("Mama's 100% Pharmacy")))->toHaveCount(1)
        ->and(app(DuplicateFinder::class)->find(duplicateApplication("x'; drop table partners; --")))->toBeEmpty()
        ->and(app(DuplicateFinder::class)->find(duplicateApplication('%')))->toBeEmpty()
        ->and(Partner::query()->count())->toBe(1);
});

it('finds partners with the same CAC number, except the one given', function () {
    $mine = $this->partner(['cac_no' => 'RC1234567']);
    $other = $this->partner(['cac_no' => 'RC1234567']);
    $this->partner(['cac_no' => 'RC7654321']);

    expect(app(DuplicateFinder::class)->findByCac('RC1234567', $mine)->pluck('id')->all())->toBe([$other->id]);
});

it('matches a contact phone only once that partner has confirmed it', function () {
    $this->partner(['trading_name' => 'Totally Different Stores', 'state' => 'KN', 'contact_phone_confirmed_at' => null, ...phoneOf('0803 412 7756')]);

    expect(app(DuplicateFinder::class)->find(duplicateApplication()))->toHaveCount(0);
});
