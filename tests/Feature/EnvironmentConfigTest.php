<?php

declare(strict_types=1);

/**
 * @return array<string, string>
 */
function envFileValues(string $file): array
{
    $values = [];
    foreach (file(base_path($file), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (preg_match('/^([A-Z][A-Z0-9_]*)=(.*)$/', $line, $m) === 1) {
            $values[$m[1]] = trim($m[2], '"');
        }
    }

    return $values;
}

test('env example lists exactly the deployment variables', function () {
    $doc = (string) file_get_contents(base_path('docs/DEPLOYMENT.md'));
    preg_match('/## 5\. Environment variables.*?```\n(.*?)```/s', $doc, $block);
    expect($block)->not->toBeEmpty();
    preg_match_all('/\b([A-Z][A-Z0-9_]+)=/', $block[1], $documented);

    $expected = array_merge($documented[1], ['MAIL_MAILER', 'MAIL_HOST', 'MAIL_PORT']);
    sort($expected);
    $keys = array_keys(envFileValues('.env.example'));
    sort($keys);

    expect($keys)->toBe($expected);
});

test('env example has the local values', function () {
    $values = envFileValues('.env.example');

    expect($values['APP_NAME'])->toBe('Platform')
        ->and($values['APP_ENV'])->toBe('local')
        ->and($values['DB_CONNECTION'])->toBe('pgsql')
        ->and($values['DB_DATABASE'])->toBe('app')
        ->and($values['INSTALL_TOKEN'])->toBe('')
        ->and($values['HASH_KEY'])->toBe('')
        ->and($values['APP_KEY'])->toBe('');
});

test('env testing example uses the test database and fast drivers', function () {
    $values = envFileValues('.env.testing.example');

    expect($values['APP_ENV'])->toBe('testing')
        ->and($values['DB_CONNECTION'])->toBe('pgsql')
        ->and($values['DB_DATABASE'])->toBe('app_test')
        ->and($values['CACHE_STORE'])->toBe('array')
        ->and($values['QUEUE_CONNECTION'])->toBe('sync')
        ->and($values['SESSION_DRIVER'])->toBe('array')
        ->and($values['MAIL_MAILER'])->toBe('array')
        ->and($values['HASH_KEY'])->toStartWith('base64:')
        ->and(strlen((string) base64_decode(substr($values['HASH_KEY'], 7), true)))->toBe(32)
        ->and($values)->not->toHaveKey('BCRYPT_ROUNDS');
});

test('config defaults are neutral', function () {
    expect(config('hashing.driver'))->toBe('argon2id')
        ->and(config('cache.prefix'))->toStartWith('app-cache-') // parallel runs append a process token
        ->and(config('session.cookie'))->toBe('app-session')
        ->and(config('database.redis.options.prefix'))->toBe('app-database-')
        ->and(config('database.connections'))->toHaveKey('sqlite');
});

test('config files default to platform and pgsql', function () {
    expect((string) file_get_contents(config_path('app.php')))->toContain("env('APP_NAME', 'Platform')")
        ->and((string) file_get_contents(config_path('database.php')))->toContain("env('DB_CONNECTION', 'pgsql')");
});

test('platform config reads the keys', function () {
    expect(array_keys((array) config('platform')))->toBe(['hash_key', 'install_token'])
        ->and(config('platform.hash_key'))->toBe(env('HASH_KEY'));
});

test('tests run on the pgsql test database', function () {
    expect(config('database.default'))->toBe('pgsql')
        ->and(config('database.connections.pgsql.database'))->toStartWith('app_test'); // parallel runs append a process token
});
