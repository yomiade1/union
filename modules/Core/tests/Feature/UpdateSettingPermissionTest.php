<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Modules\Core\Actions\UpdateSetting;

it('refuses a user without the setting permission', function () {
    $user = $this->staff(['core.admin.access', 'core.brand.manage']);

    app(UpdateSetting::class)->handle($user, 'core.announcement.text', 'Hello');
})->throws(AuthorizationException::class);

it('lets a user with the setting permission change it', function () {
    $user = $this->staff(['core.admin.access', 'core.settings.manage']);

    app(UpdateSetting::class)->handle($user, 'core.announcement.text', 'Hello');

    expect(setting('core.announcement.text'))->toBe('Hello');
});

it('refuses an unknown system actor', function () {
    app(UpdateSetting::class)->handle('someone', 'core.announcement.text', 'Hello');
})->throws(AuthorizationException::class);
