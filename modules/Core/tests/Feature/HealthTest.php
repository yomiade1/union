<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Livewire\Livewire;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Errors\ErrorRecorder;
use Modules\Core\Health\Checks;
use Modules\Core\Health\HealthCheck;
use Modules\Core\Health\HealthResult;
use Modules\Core\Health\HealthRunner;
use Modules\Core\Health\HealthStatus;
use Modules\Core\Jobs\QueueHeartbeat;
use Modules\Core\Jobs\SchedulerHeartbeat;
use Modules\Core\Panels\Admin\Pages\HealthPage;

function status(HealthCheck $check): HealthStatus
{
    return $check->run()->status;
}

function fakeMasters(array $masters): void
{
    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->shouldReceive('all')->andReturn($masters);
    app()->instance(MasterSupervisorRepository::class, $repository);
}

it('checks the database and its size', function () {
    $check = app(Checks\Database::class);

    expect(status($check))->toBe(HealthStatus::Ok)
        ->and($check->forSize(39 * 1024 ** 3)->status)->toBe(HealthStatus::Ok)
        ->and($check->forSize(41 * 1024 ** 3)->status)->toBe(HealthStatus::Warning);

    app(UpdateSetting::class)->handle('system', 'core.health.db_size_warn_gb', 100);
    expect($check->forSize(41 * 1024 ** 3)->status)->toBe(HealthStatus::Ok);
});

it('fails the database check when the database does not answer', function () {
    DB::shouldReceive('connection->select')->andThrow(new RuntimeException('down'));
    $result = app(HealthRunner::class)->run([Checks\Database::class]);

    expect($result['database']->status)->toBe(HealthStatus::Failed);
});

it('checks the cache', function () {
    expect(status(app(Checks\Cache::class)))->toBe(HealthStatus::Ok);

    $broken = Mockery::mock(Illuminate\Contracts\Cache\Repository::class);
    $broken->shouldReceive('put', 'forget')->andReturnTrue();
    $broken->shouldReceive('get')->andReturnNull();
    expect(status(new Checks\Cache($broken)))->toBe(HealthStatus::Failed);
});

it('checks the scheduler heartbeat', function () {
    $check = app(Checks\SchedulerHeartbeat::class);
    expect(status($check))->toBe(HealthStatus::Failed);

    (new SchedulerHeartbeat)->handle(Cache::store());
    expect(status($check))->toBe(HealthStatus::Ok);

    Carbon::setTestNow(now()->addMinutes(4));
    expect(status($check))->toBe(HealthStatus::Failed);
    Carbon::setTestNow();
});

it('checks a heartbeat on every queue', function () {
    $check = app(Checks\QueueHeartbeat::class);
    expect(status($check))->toBe(HealthStatus::Failed);

    foreach (QueueHeartbeat::QUEUES as $queue) {
        (new QueueHeartbeat)->onQueue($queue)->handle(Cache::store());
    }
    expect(status($check))->toBe(HealthStatus::Ok);

    Cache::put(QueueHeartbeat::KEY_PREFIX.'bulk', now()->subMinutes(5)->getTimestamp());
    expect($check->run()->status)->toBe(HealthStatus::Failed)
        ->and($check->run()->text())->toContain('bulk');
});

it('checks free disk space', function (float $free, HealthStatus $expected) {
    $check = new Checks\Disk(fn (string $path): array => [$free, 100.0]);

    expect(status($check))->toBe($expected);
})->with([
    [50.0, HealthStatus::Ok],
    [15.0, HealthStatus::Warning],
    [5.0, HealthStatus::Failed],
]);

it('checks failed jobs in the last day', function (int $count, HealthStatus $expected) {
    for ($i = 0; $i < $count; $i++) {
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'redis', 'queue' => 'default',
            'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
    }
    DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'redis', 'queue' => 'default',
        'payload' => '{}', 'exception' => 'old', 'failed_at' => now()->subDays(2)]);

    expect(status(app(Checks\FailedJobs::class)))->toBe($expected);
})->with([
    [0, HealthStatus::Ok],
    [3, HealthStatus::Warning],
    [51, HealthStatus::Failed],
]);

it('checks open error groups', function (int $count, HealthStatus $expected) {
    for ($i = 0; $i < $count; $i++) {
        app(ErrorRecorder::class)->group('TestError', 'Broke', 'app/x.php', $i);
    }

    expect(status(app(Checks\ErrorGroups::class)))->toBe($expected);
})->with([
    [0, HealthStatus::Ok],
    [2, HealthStatus::Warning],
    [51, HealthStatus::Failed],
]);

it('checks Horizon', function () {
    fakeMasters([(object) ['status' => 'running']]);
    expect(status(app(Checks\Horizon::class)))->toBe(HealthStatus::Ok);

    fakeMasters([(object) ['status' => 'paused']]);
    expect(status(app(Checks\Horizon::class)))->toBe(HealthStatus::Warning);

    fakeMasters([]);
    expect(status(app(Checks\Horizon::class)))->toBe(HealthStatus::Failed);
});

it('checks the mailer', function () {
    expect(status(app(Checks\Mail::class)))->toBe(HealthStatus::Ok);

    app()->instance('env', 'production');
    config(['mail.default' => 'log']);
    expect(status(app(Checks\Mail::class)))->toBe(HealthStatus::Warning);
    app()->instance('env', 'testing');

    config(['mail.default' => 'nothing']);
    expect(status(app(Checks\Mail::class)))->toBe(HealthStatus::Failed);
});

it('answers /up with 200 when healthy', function () {
    $this->get('/up')->assertOk();
});

it('answers /up with 500 when the database check fails', function () {
    app()->instance(Checks\Database::class, new class implements HealthCheck
    {
        public function name(): string
        {
            return 'database';
        }

        public function run(): HealthResult
        {
            throw new RuntimeException('Database down');
        }
    });

    $this->get('/up')->assertStatus(500);
});

it('shows the health page and runs the checks again', function () {
    fakeMasters([]);
    $this->asStaff(['core.health.view']);

    $this->get('/admin/health')->assertOk()->assertSee('data-help="core.admin.health"', false)->assertSee('Queue monitor');

    Livewire::test(HealthPage::class)->callAction('run')->assertHasNoActionErrors()->assertSee('Not working');
});

it('shows the worst status on the dashboard', function () {
    fakeMasters([]);
    $this->asStaff(['core.health.view']);

    $this->get('/admin')->assertOk()->assertSee('Something is not working.')->assertSee('The queue monitor is not running');
});

it('needs core.health.view for the health page', function () {
    $this->asStaff(['core.settings.manage']);

    $this->get('/admin/health')->assertForbidden();
});
