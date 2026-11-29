<?php

declare(strict_types=1);

use App\Http\Middleware\AdminIpAllowlist;
use App\Http\Middleware\PermissionsPolicy;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Modules\Core\Errors\ErrorRecorder;
use Modules\Core\Http\Middleware\EnsureInstalled;
use Modules\Core\Http\Middleware\SetLocale;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Until setup has finished, pages send people to /install; after, /install is 404.
        $middleware->web(prepend: [EnsureInstalled::class], append: [SetLocale::class, SecurityHeaders::class, 'throttle:web']);

        // The maintenance check runs before cookies are decrypted, so its bypass cookie stays plain.
        // `theme` (light, dark or auto) is written by the themeToggle script in the browser.
        $middleware->encryptCookies(except: ['laravel_maintenance', 'theme']);

        // Members sign in with a phone number and a code; signed-in people go to the member app.
        $middleware->redirectGuestsTo(fn () => route('identity.sign_in'));
        $middleware->redirectUsersTo('/app');

        $middleware->alias([
            'locale' => SetLocale::class,
            'admin-ip' => AdminIpAllowlist::class,
            'permissions-policy' => PermissionsPolicy::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Error groups (System → Errors); normal reporting carries on after this.
        $exceptions->report(fn (Throwable $e) => app(ErrorRecorder::class)->record($e));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
