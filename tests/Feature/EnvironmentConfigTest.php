<?php

namespace Tests\Feature;

use Tests\TestCase;

class EnvironmentConfigTest extends TestCase
{
    public function test_env_example_lists_exactly_the_deployment_variables(): void
    {
        $doc = (string) file_get_contents(base_path('docs/DEPLOYMENT.md'));
        preg_match('/## 5\. Environment variables.*?```\n(.*?)```/s', $doc, $block);
        $this->assertNotEmpty($block, 'DEPLOYMENT.md §5 has no variable block');
        preg_match_all('/\b([A-Z][A-Z0-9_]+)=/', $block[1], $documented);

        $expected = array_merge($documented[1], ['MAIL_MAILER', 'MAIL_HOST', 'MAIL_PORT']);
        sort($expected);

        $this->assertSame($expected, $this->keys('.env.example'));
    }

    public function test_env_example_has_the_local_values(): void
    {
        $values = $this->values('.env.example');

        $this->assertSame('Platform', $values['APP_NAME']);
        $this->assertSame('local', $values['APP_ENV']);
        $this->assertSame('pgsql', $values['DB_CONNECTION']);
        $this->assertSame('app', $values['DB_DATABASE']);
        $this->assertSame('', $values['INSTALL_TOKEN']);
        $this->assertSame('', $values['HASH_KEY']);
        $this->assertSame('', $values['APP_KEY']);
    }

    public function test_env_testing_example_uses_the_test_database_and_fast_drivers(): void
    {
        $values = $this->values('.env.testing.example');

        $this->assertSame('testing', $values['APP_ENV']);
        $this->assertSame('pgsql', $values['DB_CONNECTION']);
        $this->assertSame('app_test', $values['DB_DATABASE']);
        $this->assertSame('array', $values['CACHE_STORE']);
        $this->assertSame('sync', $values['QUEUE_CONNECTION']);
        $this->assertSame('array', $values['SESSION_DRIVER']);
        $this->assertSame('array', $values['MAIL_MAILER']);
        $this->assertStringStartsWith('base64:', $values['HASH_KEY']);
        $this->assertSame(32, strlen((string) base64_decode(substr($values['HASH_KEY'], 7), true)));
        $this->assertArrayNotHasKey('BCRYPT_ROUNDS', $values);
    }

    public function test_config_defaults_are_neutral(): void
    {
        $this->assertSame('argon2id', config('hashing.driver'));
        $this->assertSame('app-cache-', config('cache.prefix'));
        $this->assertSame('app-session', config('session.cookie'));
        $this->assertSame('app-database-', config('database.redis.options.prefix'));
        $this->assertArrayHasKey('sqlite', config('database.connections'));
    }

    public function test_config_files_default_to_platform_and_pgsql(): void
    {
        $this->assertStringContainsString("env('APP_NAME', 'Platform')", (string) file_get_contents(config_path('app.php')));
        $this->assertStringContainsString("env('DB_CONNECTION', 'pgsql')", (string) file_get_contents(config_path('database.php')));
    }

    public function test_platform_config_reads_the_keys(): void
    {
        $this->assertSame(['hash_key', 'install_token'], array_keys(config('platform')));
        $this->assertSame(env('HASH_KEY'), config('platform.hash_key'));
    }

    /**
     * @return list<string>
     */
    private function keys(string $file): array
    {
        $keys = array_keys($this->values($file));
        sort($keys);

        return $keys;
    }

    /**
     * @return array<string, string>
     */
    private function values(string $file): array
    {
        $values = [];
        foreach (file(base_path($file), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match('/^([A-Z][A-Z0-9_]*)=(.*)$/', $line, $m) === 1) {
                $values[$m[1]] = trim($m[2], '"');
            }
        }

        return $values;
    }
}
