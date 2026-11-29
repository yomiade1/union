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

it('does not count a role held in an organisation for a platform setting', function () {
    $tree = $this->organisationTree();
    $user = $this->orgUser($tree['union'], ['core.settings.manage']);

    app(UpdateSetting::class)->handle($user, 'core.announcement.text', 'Hello');
})->throws(AuthorizationException::class);

it('lets an organisation decide: the permission held at an ancestor allows it there', function () {
    $tree = $this->organisationTree();
    $user = $this->orgUser($tree['union'], ['core.settings.manage']);
    $outsider = $this->orgUser($tree['other_union'], ['core.settings.manage']);

    expect($tree['branch']->userMay($user, 'core.settings.manage'))->toBeTrue()
        ->and($tree['union']->userMay($user, 'core.settings.manage'))->toBeTrue()
        ->and($tree['branch']->userMay($outsider, 'core.settings.manage'))->toBeFalse()
        ->and($tree['branch']->userMay($user, 'core.brand.manage'))->toBeFalse();
});
