<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Health\HealthResult;
use Modules\Partners\Checks\CheckDriver;
use Modules\Partners\Checks\CheckInput;
use Modules\Partners\Checks\CheckManager;
use Modules\Partners\Checks\CheckResult;
use Modules\Partners\Checks\CheckStatus;
use Modules\Partners\Checks\FakeCheckDriver;
use Modules\Partners\Enums\CacType;
use Modules\Partners\Enums\CheckType;

it('uses the fake driver by default and the driver named in the setting', function () {
    $manager = app(CheckManager::class);
    expect($manager->driver())->toBeInstanceOf(FakeCheckDriver::class)
        ->and($manager->driver()->name())->toBe('fake');

    $stub = new class implements CheckDriver
    {
        public function name(): string
        {
            return 'dojah';
        }

        public function supports(CheckType $type): bool
        {
            return true;
        }

        public function check(CheckType $type, CheckInput $input): CheckResult
        {
            return CheckResult::notFound();
        }

        public function banks(): array
        {
            return [];
        }

        public function health(): HealthResult
        {
            return HealthResult::ok('partners.health.checks.ok');
        }
    };
    $manager->extend('dojah', fn () => $stub);
    app(UpdateSetting::class)->handle('system', 'partners.checks.driver', 'dojah');

    expect($manager->driver())->toBe($stub);
});

it('answers unavailable for every type and lists no banks when the fake runs in production', function () {
    $this->app['env'] = 'production';
    $driver = app(CheckManager::class)->driver();

    foreach (CheckType::cases() as $type) {
        $result = $driver->check($type, new CheckInput('RC1234567', cacType: CacType::Rc, bankCode: '058', name: 'Adebayo Stores'));
        expect($result->status)->toBe(CheckStatus::Unavailable)
            ->and($result->error)->toBe('not_configured')
            ->and($result->data)->toBe([]);
    }
    expect($driver->banks())->toBe([]);
});

it('gives fixed answers outside production', function () {
    $driver = $this->fakeChecks();

    expect($driver->check(CheckType::Tin, new CheckInput('12345678-0000'))->status)->toBe(CheckStatus::NotFound)
        ->and($driver->check(CheckType::Tin, new CheckInput('12345678-0999'))->error)->toBe('timeout')
        ->and($driver->check(CheckType::Cac, new CheckInput('RC1234567', cacType: CacType::Rc))->data['legal_name'])->toBe('TEST BUSINESS LIMITED')
        ->and($driver->check(CheckType::Cac, new CheckInput('RC1234567', cacType: CacType::Rc))->data['registered_on'])->toBe(now()->subYears(2)->toDateString())
        ->and($driver->banks())->toBe(['044' => 'Access Bank', '058' => 'GTBank', '011' => 'First Bank', '033' => 'UBA', '057' => 'Zenith Bank', '999' => 'Test Bank'])
        ->and($driver->calls())->toHaveCount(4);
});
