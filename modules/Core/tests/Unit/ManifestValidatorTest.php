<?php

declare(strict_types=1);

use App\Support\Modules\InvalidManifest;
use App\Support\Modules\ManifestValidator;
use App\Support\Modules\ModuleLoader;
use App\Support\Modules\ModuleManifest;
use Modules\Core\CoreServiceProvider;
use Tests\Fixtures\Settings\DemoSchema;

function blogPath(): string
{
    return base_path('tests/Fixtures/modules/valid/Blog');
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function blogManifest(array $overrides = []): array
{
    return array_merge([
        'name' => 'Blog',
        'label' => 'blog.module.label',
        'version' => '1.0.0',
        'requires' => [],
        'can_disable' => true,
        'providers' => [CoreServiceProvider::class],
        'routes' => ['web' => 'routes/web.php'],
        'permissions' => ['blog.post.view', 'blog.post.manage'],
        'nav' => [['panel' => 'admin', 'group' => 'content', 'label' => 'blog.nav', 'icon' => 'book', 'permission' => 'blog.post.view']],
        'events' => [],
        'schedule' => [],
        'help_keys' => ['blog.list', 'blog.post.detail'],
    ], $overrides);
}

it('accepts a valid manifest', function () {
    $manifest = (new ManifestValidator)->validate(blogManifest(), blogPath());

    expect($manifest)->toBeInstanceOf(ModuleManifest::class)
        ->and($manifest->name)->toBe('Blog')
        ->and($manifest->key())->toBe('blog')
        ->and($manifest->canDisable)->toBeTrue()
        ->and($manifest->permissions)->toBe(['blog.post.view', 'blog.post.manage']);
});

it('fails without a name', function () {
    $raw = blogManifest();
    unset($raw['name']);

    expect(fn () => (new ManifestValidator)->validate($raw, blogPath()))
        ->toThrow(InvalidManifest::class, 'name');
});

it('fails when the name does not match the folder', function () {
    expect(fn () => (new ManifestValidator)->validate(blogManifest(['name' => 'Shop']), blogPath()))
        ->toThrow(InvalidManifest::class, 'name');
});

it('fails on a badly formed permission', function () {
    expect(fn () => (new ManifestValidator)->validate(blogManifest(['permissions' => ['blog.Post']]), blogPath()))
        ->toThrow(InvalidManifest::class, 'permissions');
});

it('fails on a permission that does not start with the module key', function () {
    expect(fn () => (new ManifestValidator)->validate(blogManifest(['permissions' => ['shop.post.view']]), blogPath()))
        ->toThrow(InvalidManifest::class, 'permissions');
});

it('fails on an unknown key', function () {
    expect(fn () => (new ManifestValidator)->validate(blogManifest(['permisions' => []]), blogPath()))
        ->toThrow(InvalidManifest::class, 'permisions');
});

it('fails on a provider class that does not exist', function () {
    expect(fn () => (new ManifestValidator)->validate(blogManifest(['providers' => ['Modules\\Nope\\NopeServiceProvider']]), blogPath()))
        ->toThrow(InvalidManifest::class, 'providers');
});

it('names the module path in the message', function () {
    expect(fn () => (new ManifestValidator)->validate(blogManifest(['version' => 'one']), blogPath()))
        ->toThrow(InvalidManifest::class, blogPath());
});

it('accepts a settings class that implements SettingsSchema', function () {
    $manifest = (new ManifestValidator)->validate(blogManifest(['settings' => DemoSchema::class]), blogPath());

    expect($manifest->settings)->toBe(DemoSchema::class);
});

it('fails for a settings class that does not implement SettingsSchema', function (string $class) {
    (new ManifestValidator)->validate(blogManifest(['settings' => $class]), blogPath());
})->with([CoreServiceProvider::class, 'Modules\\Blog\\Settings\\Missing'])
    ->throws(InvalidManifest::class, 'settings');

it('accepts scheduled jobs, commands, time zones and queues', function () {
    $manifest = (new ManifestValidator)->validate(blogManifest(['schedule' => [
        ['job' => CoreServiceProvider::class, 'cron' => '* * * * *', 'queues' => ['default', 'bulk']],
        ['command' => 'horizon:snapshot', 'cron' => '*/5 * * * *', 'timezone' => 'Africa/Lagos'],
    ]]), blogPath());

    expect($manifest->schedule)->toBe([
        ['job' => CoreServiceProvider::class, 'command' => null, 'cron' => '* * * * *', 'timezone' => null, 'queues' => ['default', 'bulk']],
        ['job' => null, 'command' => 'horizon:snapshot', 'cron' => '*/5 * * * *', 'timezone' => 'Africa/Lagos', 'queues' => []],
    ]);
});

it('fails on a badly formed schedule item', function (array $item) {
    expect(fn () => (new ManifestValidator)->validate(blogManifest(['schedule' => [$item]]), blogPath()))
        ->toThrow(InvalidManifest::class, 'schedule');
})->with([
    'job and command' => [['job' => 'X', 'command' => 'y', 'cron' => '* * * * *']],
    'neither' => [['cron' => '* * * * *']],
    'short cron' => [['command' => 'y', 'cron' => '* * *']],
    'bad time zone' => [['command' => 'y', 'cron' => '* * * * *', 'timezone' => 'Mars/Base']],
    'queues on a command' => [['command' => 'y', 'cron' => '* * * * *', 'queues' => ['default']]],
    'unknown key' => [['command' => 'y', 'cron' => '* * * * *', 'when' => 'now']],
]);

it('accepts org_permissions that are also in permissions', function () {
    $manifest = (new ManifestValidator)->validate(blogManifest(['org_permissions' => ['blog.post.view']]), blogPath());

    expect($manifest->orgPermissions)->toBe(['blog.post.view'])
        ->and(ModuleManifest::fromArray($manifest->toArray())->orgPermissions)->toBe(['blog.post.view']);
});

it('fails when an org permission is not in permissions', function () {
    expect(fn () => (new ManifestValidator)->validate(blogManifest(['org_permissions' => ['blog.post.publish']]), blogPath()))
        ->toThrow(InvalidManifest::class, 'org_permissions');
});

it('fails when org_permissions is not a list', function () {
    expect(fn () => (new ManifestValidator)->validate(blogManifest(['org_permissions' => 'blog.post.view']), blogPath()))
        ->toThrow(InvalidManifest::class, 'org_permissions');
});

it('accepts partner_permissions that are also in permissions', function () {
    $manifest = (new ManifestValidator)->validate(blogManifest(['partner_permissions' => ['blog.post.view']]), blogPath());

    expect($manifest->partnerPermissions)->toBe(['blog.post.view'])
        ->and(ModuleManifest::fromArray($manifest->toArray())->partnerPermissions)->toBe(['blog.post.view']);
});

it('fails when a partner permission is not in permissions', function () {
    expect(fn () => (new ManifestValidator)->validate(blogManifest(['partner_permissions' => ['blog.post.publish']]), blogPath()))
        ->toThrow(InvalidManifest::class, 'partner_permissions');
});

it('accepts a union route file', function () {
    $path = base_path('tests/Fixtures/modules/union-routes/Rota');
    $raw = require $path.'/module.php';

    $manifest = (new ManifestValidator)->validate($raw, $path);

    expect($manifest->routes)->toBe(['union' => 'routes/union.php']);
});

it('fails on an unknown route group', function () {
    // S4.04 made `partner` a route group; `cashier` is not one.
    expect(fn () => (new ManifestValidator)->validate(blogManifest(['routes' => ['cashier' => 'routes/web.php']]), blogPath()))
        ->toThrow(InvalidManifest::class, 'unknown route group [cashier]');
});

it('accepts a partner route file', function () {
    $manifest = (new ManifestValidator)->validate(
        ['name' => 'Till', 'label' => 'till.module.label', 'version' => '1.0.0', 'routes' => ['partner' => 'routes/partner.php']],
        base_path('tests/Fixtures/modules/partner-routes/Till'),
    );

    expect($manifest->routes)->toBe(['partner' => 'routes/partner.php']);
});

it('accepts terms', function () {
    $manifest = (new ManifestValidator)->validate(blogManifest(['terms' => [
        'post_kind' => [
            ['slug' => 'news', 'name' => 'blog.terms.post_kind.news', 'sort' => 5, 'icon' => 'book'],
            ['slug' => 'how_to', 'name' => 'blog.terms.post_kind.how_to'],
        ],
    ]]), blogPath());

    expect($manifest->terms)->toBe(['post_kind' => [
        ['slug' => 'news', 'name' => 'blog.terms.post_kind.news', 'sort' => 5, 'icon' => 'book'],
        ['slug' => 'how_to', 'name' => 'blog.terms.post_kind.how_to', 'sort' => null, 'icon' => null],
    ]])->and(ModuleManifest::fromArray($manifest->toArray())->terms)->toBe($manifest->terms);
});

it('fails on badly formed terms', function (array $terms) {
    expect(fn () => (new ManifestValidator)->validate(blogManifest(['terms' => $terms]), blogPath()))
        ->toThrow(InvalidManifest::class, 'terms');
})->with([
    'bad slug' => [['post_kind' => [['slug' => 'How-To', 'name' => 'blog.x']]]],
    'bad taxonomy name' => [['Post Kind' => [['slug' => 'news', 'name' => 'blog.x']]]],
    'slug declared twice' => [['post_kind' => [['slug' => 'news', 'name' => 'blog.x'], ['slug' => 'news', 'name' => 'blog.y']]]],
    'no name' => [['post_kind' => [['slug' => 'news']]]],
    'unknown field' => [['post_kind' => [['slug' => 'news', 'name' => 'blog.x', 'colour' => 'red']]]],
    'sort not a number' => [['post_kind' => [['slug' => 'news', 'name' => 'blog.x', 'sort' => 'first']]]],
    'not a list' => [['post_kind' => ['news' => ['slug' => 'news', 'name' => 'blog.x']]]],
]);

it('fails when two modules declare the same term', function () {
    $loader = new ModuleLoader(base_path('tests/Fixtures/modules/terms-duplicate'));

    expect(fn () => $loader->discover())->toThrow(InvalidManifest::class, 'terms');
});
