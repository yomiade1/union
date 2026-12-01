<?php

declare(strict_types=1);

use Modules\Core\Health\HealthRunner;
use Modules\Core\Health\HealthStatus;
use Modules\Partners\Health\IdentityChecksHealth;

it('warns when the fake driver runs in production', function () {
    $this->app['env'] = 'production';

    $result = app(IdentityChecksHealth::class)->run();

    expect($result->status)->toBe(HealthStatus::Warning)
        ->and($result->text())->toBe('Business checks are not set up. Partners upload documents instead.');
});

it('keeps the driver\'s answer for 10 minutes', function () {
    $fake = $this->fakeChecks();
    $check = app(IdentityChecksHealth::class);

    expect($check->run()->status)->toBe(HealthStatus::Ok);
    $check->run();
    expect($fake->healthCalls)->toBe(1);

    $this->travel(11)->minutes();
    $check->run();
    expect($fake->healthCalls)->toBe(2);
});

it('is one of the checks on System → Health', function () {
    $names = array_map(fn ($check): string => $check->name(), iterator_to_array(app()->tagged(HealthRunner::TAG)));

    expect($names)->toContain('identity_checks')
        ->and(__('core.health.checks.identity_checks'))->toBe('Business checks');
});
