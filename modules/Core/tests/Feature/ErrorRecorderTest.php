<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Errors\ErrorRecorder;
use Modules\Core\Errors\SystemError;
use Modules\Core\Panels\Admin\Resources\SystemErrorsResource\Pages\ListSystemErrors;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

function sameError(): RuntimeException
{
    return new RuntimeException('Order failed for 08034127756 and ada@example.com');
}

it('groups the same error in one row', function () {
    $recorder = app(ErrorRecorder::class);
    foreach ([1, 2] as $i) {
        $recorder->record(sameError());
    }

    $error = SystemError::query()->sole();
    expect($error->count)->toBe(2)
        ->and($error->class)->toBe(RuntimeException::class)
        ->and($error->file)->toBe('modules/Core/tests/Feature/ErrorRecorderTest.php')
        ->and($error->resolved_at)->toBeNull();
});

it('re-opens a resolved group when it happens again', function () {
    app(ErrorRecorder::class)->record(sameError());
    SystemError::query()->update(['resolved_at' => now()->subHour()]);

    app(ErrorRecorder::class)->record(sameError());

    $error = SystemError::query()->sole();
    expect($error->resolved_at)->toBeNull()
        ->and($error->reopened_at)->not->toBeNull()
        ->and($error->count)->toBe(2);
});

it('masks phone numbers and emails in the message', function () {
    app(ErrorRecorder::class)->record(sameError());

    $message = SystemError::query()->sole()->message;
    expect($message)->not->toContain('08034127756')
        ->not->toContain('ada@example.com')
        ->toStartWith('Order failed for');
});

it('keeps bound values out of query errors', function () {
    try {
        // In its own transaction, so the failed query does not end the test's transaction.
        DB::transaction(fn () => DB::table('users')->where('email', 'ada@example.com')->where('nope', 'secret-value')->first());
    } catch (Throwable $e) {
        app(ErrorRecorder::class)->record($e);
    }

    expect(SystemError::query()->sole()->message)->not->toContain('secret-value')->toContain('?');
});

it('never throws when it cannot record', function () {
    DB::shouldReceive('connection')->andThrow(new RuntimeException('database down'));
    app()->instance('db', DB::getFacadeRoot());

    app(ErrorRecorder::class)->record(sameError());
})->throwsNoExceptions();

it('skips expected exceptions', function (Throwable $e) {
    app(ErrorRecorder::class)->record($e);

    expect(SystemError::query()->count())->toBe(0);
})->with([
    fn () => ValidationException::withMessages(['x' => 'y']),
    fn () => new AuthenticationException,
    fn () => new AuthorizationException,
    fn () => new NotFoundHttpException,
    fn () => new TokenMismatchException,
]);

it('records reported exceptions through the exception handler', function () {
    report(sameError());

    expect(SystemError::query()->count())->toBe(1);
});

it('records CSP reports as error groups', function () {
    foreach ([1, 2] as $i) {
        $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], json_encode([
            'csp-report' => ['document-uri' => 'https://example.com/deals?x=1', 'violated-directive' => 'script-src-elem', 'blocked-uri' => 'https://evil.example/x.js'],
        ]))->assertNoContent();
    }

    $error = SystemError::query()->sole();
    expect($error->class)->toBe('CspViolation')->and($error->count)->toBe(2);
});

it('lists errors and marks one resolved', function () {
    app(ErrorRecorder::class)->record(sameError());
    $error = SystemError::query()->sole();
    $this->asStaff(['core.health.view']);

    $this->get('/admin/system-errors')->assertOk()->assertSee('RuntimeException');
    $this->get('/admin/system-errors/'.$error->id)->assertOk();

    Livewire::test(ListSystemErrors::class)->callAction(TestAction::make('resolve')->table($error));

    expect($error->fresh()?->resolved_at)->not->toBeNull()
        ->and(AuditEntry::query()->where('action', 'core.system_error.resolved')->count())->toBe(1);
});

it('needs core.health.view for the errors list', function () {
    $this->asStaff(['core.settings.manage']);

    $this->get('/admin/system-errors')->assertForbidden();
});
