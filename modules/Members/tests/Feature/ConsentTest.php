<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Actions\SaveTranslation;
use Modules\Members\Actions\RecordConsent;
use Modules\Members\Enums\ConsentPurpose;
use Modules\Members\Enums\ConsentSource;
use Modules\Members\Models\Consent;
use Modules\Members\Support\ConsentWording;

beforeEach(function () {
    $this->person = $this->member();
});

it('keeps consents append only in the database', function () {
    $consent = app(RecordConsent::class)->handle($this->person, ConsentPurpose::Deals, true, ConsentSource::Joining, '102.89.4.7');

    expect(fn () => DB::transaction(fn () => DB::table('consents')->where('id', $consent?->id)->update(['granted' => false])))
        ->toThrow(QueryException::class, 'consents is append-only');
    expect(Consent::current($this->person, ConsentPurpose::Deals))->toBeTrue();
});

it('follows the latest row', function () {
    expect(Consent::current($this->person, ConsentPurpose::Deals))->toBeFalse();

    $record = app(RecordConsent::class);
    $record->handle($this->person, ConsentPurpose::Deals, true, ConsentSource::Joining, null);
    expect(Consent::current($this->person, ConsentPurpose::Deals))->toBeTrue()
        ->and(Consent::current($this->person, ConsentPurpose::UnionNews))->toBeFalse();

    $record->handle($this->person, ConsentPurpose::Deals, false, ConsentSource::Settings, null);
    expect(Consent::current($this->person, ConsentPurpose::Deals))->toBeFalse()
        ->and(Consent::query()->where('user_id', $this->person->id)->count())->toBe(2);
});

it('writes no row when nothing changes', function () {
    $record = app(RecordConsent::class);

    expect($record->handle($this->person, ConsentPurpose::Programmes, false, ConsentSource::Joining, null))->toBeNull();
    $record->handle($this->person, ConsentPurpose::Programmes, true, ConsentSource::Joining, null);
    expect($record->handle($this->person, ConsentPurpose::Programmes, true, ConsentSource::Settings, null))->toBeNull()
        ->and(Consent::query()->count())->toBe(1);
});

it('gives a new version when the English wording is changed', function () {
    $before = ConsentWording::version(ConsentPurpose::Payslip);
    expect($before)->toMatch('/^[0-9a-f]{12}$/')
        ->and(ConsentWording::version(ConsentPurpose::Payslip))->toBe($before);

    $admin = $this->staff(['core.admin.access', 'core.translations.manage']);
    app(SaveTranslation::class)->handle($admin, 'en', 'members.verify.payslip_consent', 'I agree that my union and :brand may see this photo to check I am a member.');

    $after = ConsentWording::version(ConsentPurpose::Payslip);
    expect($after)->not->toBe($before);

    app(RecordConsent::class)->handle($this->person, ConsentPurpose::Payslip, true, ConsentSource::Payslip, null);
    expect(Consent::query()->sole()->version)->toBe($after);
});
