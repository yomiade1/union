<?php

declare(strict_types=1);

namespace Modules\Core\Install\Steps;

use App\Support\Security\Hasher;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Modules\Core\Health\Checks;
use Modules\Core\Health\HealthResult;
use Modules\Core\Health\HealthRunner;
use Modules\Core\Health\HealthStatus;
use Modules\Core\Jobs\QueueHeartbeat;
use Throwable;

/**
 * Step 2: the server is ready. The S1.14 health checks plus keys, storage, a
 * live queue worker, the scheduler and HTTPS. A failed check blocks Next; a
 * missing scheduler is a warning only.
 */
final readonly class Environment
{
    /** How long to wait for a worker to pick up the heartbeat jobs. */
    public const int WORKER_WAIT_SECONDS = 10;

    private const int POLL_MILLISECONDS = 500;

    /** Health checks shown as they are. */
    private const array HEALTH = [Checks\Database::class, Checks\Cache::class, Checks\Disk::class, Checks\Mail::class];

    public function __construct(
        private HealthRunner $health,
        private Config $config,
        private Filesystems $files,
        private Dispatcher $bus,
        private Application $app,
        private Request $request,
    ) {}

    /**
     * @return list<array{key: string, status: string, message: string}>
     */
    public function run(): array
    {
        $results = [];
        foreach ($this->health->run(self::HEALTH) as $name => $result) {
            $results[] = self::row($name, $result);
        }

        $results[] = self::row('app_key', $this->appKey());
        $results[] = self::row('hash_key', $this->hashKey());
        $results[] = self::row('storage', $this->storage());
        $results[] = self::row('queue_worker', $this->worker());
        $results[] = self::row('scheduler', $this->scheduler());
        $results[] = self::row('https', $this->https());

        return $results;
    }

    /**
     * @param  list<array{key: string, status: string, message: string}>  $results
     */
    public static function passes(array $results): bool
    {
        foreach ($results as $result) {
            if ($result['status'] === HealthStatus::Failed->value) {
                return false;
            }
        }

        return $results !== [];
    }

    private function appKey(): HealthResult
    {
        $key = $this->config->get('app.key');

        return is_string($key) && $key !== ''
            ? HealthResult::ok('core.install.environment.app_key_ok')
            : HealthResult::failed('core.install.environment.app_key_missing');
    }

    private function hashKey(): HealthResult
    {
        try {
            Hasher::assertKey();
        } catch (Throwable) {
            return HealthResult::failed('core.install.environment.hash_key_bad');
        }

        return HealthResult::ok('core.install.environment.hash_key_ok');
    }

    /**
     * Writes and deletes a small file on the local and public disks and the default disk.
     */
    private function storage(): HealthResult
    {
        $default = $this->config->get('filesystems.default');
        $disks = array_values(array_unique(['local', 'public', is_string($default) ? $default : 'local']));
        $failed = [];

        foreach ($disks as $disk) {
            $path = 'install-check-'.Str::random(16).'.txt';
            try {
                $storage = $this->files->disk($disk);
                $written = $storage->put($path, 'ok') && $storage->get($path) === 'ok';
                $deleted = $storage->delete($path) && ! $storage->exists($path);
                if (! $written || ! $deleted) {
                    $failed[] = $disk;
                }
            } catch (Throwable) {
                $failed[] = $disk;
            }
        }

        return $failed === []
            ? HealthResult::ok('core.install.environment.storage_ok', ['disks' => implode(', ', $disks)])
            : HealthResult::failed('core.install.environment.storage_failed', ['disks' => implode(', ', $failed)]);
    }

    /**
     * Sends a heartbeat job to every queue and waits for a worker to run them.
     */
    private function worker(): HealthResult
    {
        $check = fn (): HealthResult => $this->health->run([Checks\QueueHeartbeat::class])['queue_heartbeat']
            ?? HealthResult::failed('core.health.messages.check_error');

        $result = $check();
        if ($result->status === HealthStatus::Ok) {
            return $result;
        }

        try {
            foreach (QueueHeartbeat::QUEUES as $queue) {
                $this->bus->dispatch((new QueueHeartbeat)->onQueue($queue));
            }
        } catch (Throwable $e) {
            report($e);

            return HealthResult::failed('core.install.environment.worker_dispatch_failed');
        }

        $tries = intdiv(self::WORKER_WAIT_SECONDS * 1000, self::POLL_MILLISECONDS);
        for ($i = 0; $i < $tries; $i++) {
            $result = $check();
            if ($result->status === HealthStatus::Ok) {
                return $result;
            }
            Sleep::for(self::POLL_MILLISECONDS)->milliseconds();
        }

        return HealthResult::failed('core.install.environment.worker_missing', ['queues' => implode(', ', QueueHeartbeat::QUEUES)]);
    }

    /** Scheduled tasks may not have run yet on a new server: a warning, not a stop. */
    private function scheduler(): HealthResult
    {
        $result = $this->health->run([Checks\SchedulerHeartbeat::class])['scheduler_heartbeat']
            ?? HealthResult::failed('core.health.messages.check_error');

        return $result->status === HealthStatus::Ok
            ? $result
            : HealthResult::warning('core.install.environment.scheduler_note');
    }

    private function https(): HealthResult
    {
        if (! $this->app->isProduction()) {
            return HealthResult::ok('core.install.environment.https_not_needed');
        }

        return $this->request->isSecure()
            ? HealthResult::ok('core.install.environment.https_ok')
            : HealthResult::failed('core.install.environment.https_missing');
    }

    /**
     * @return array{key: string, status: string, message: string}
     */
    private static function row(string $key, HealthResult $result): array
    {
        return ['key' => $key, 'status' => $result->status->value, 'message' => $result->text()];
    }
}
