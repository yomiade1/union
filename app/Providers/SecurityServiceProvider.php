<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Security\CspNonce;
use App\Support\Session\DatabaseSessionHandler;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rate limiters, the CSP nonce, trusted proxies and the database session handler (docs/SECURITY.md).
 */
final class SecurityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CspNonce::class);
    }

    public function boot(): void
    {
        $proxies = config('app.trusted_proxies');
        if (is_string($proxies) && $proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map(trim(...), explode(',', $proxies)));
        }

        $this->rateLimiters();

        // Database sessions store the User-Agent header as `ua`.
        Session::extend('database', function (Application $app): DatabaseSessionHandler {
            $config = $app->make('config');
            $connection = $config->get('session.connection');

            return new DatabaseSessionHandler(
                $app->make('db')->connection(is_string($connection) ? $connection : null),
                (string) $config->get('session.table', 'sessions'),
                (int) $config->get('session.lifetime', 120),
                $app,
            );
        });
    }

    private function rateLimiters(): void
    {
        RateLimiter::for('web', fn (Request $request): Limit => $this->limit(Limit::perMinute(120)->by('ip:'.$request->ip())));

        RateLimiter::for('staff-login', function (Request $request): array {
            $email = mb_strtolower(trim((string) $request->input('email')));

            return [
                // Keyed by a hash so no email address is written to the cache.
                $this->limit(Limit::perMinute(5)->by('email:'.hash('sha256', $email.'|'.$request->ip()))),
                $this->limit(Limit::perHour(20)->by('ip:'.$request->ip())),
            ];
        });

        // Partner bank account forms (S4.17): each save checks the person's password again, so tries are counted per person.
        RateLimiter::for('bank-account', function (Request $request): array {
            $key = 'user:'.(string) ($request->user()?->getAuthIdentifier() ?? $request->ip());

            return [
                $this->limit(Limit::perMinute(5)->by('bank-account:'.$key)),
                $this->limit(Limit::perHour(20)->by('bank-account-hour:'.$key)),
            ];
        });

        // Cashier phone sign-in (S5.09): the code request and the code check, per address.
        RateLimiter::for('sign-in-code', fn (Request $request): Limit => $this->limit(Limit::perMinute(10)->by('ip:'.$request->ip())));

        RateLimiter::for('install', fn (Request $request): Limit => $this->limit(Limit::perMinute(10)->by('ip:'.$request->ip())));

        RateLimiter::for('api', function (Request $request): Limit {
            $token = $request->bearerToken();

            return $this->limit(Limit::perMinute(120)->by(
                $token !== null && $token !== '' ? 'token:'.hash('sha256', $token) : 'ip:'.$request->ip(),
            ));
        });

        // Public forms such as the union application (core.forms.per_ip_per_hour).
        RateLimiter::for('public-form', function (Request $request): Limit {
            $perHour = setting('core.forms.per_ip_per_hour');

            return $this->limit(Limit::perHour(is_int($perHour) && $perHour > 0 ? $perHour : 5)->by('ip:'.$request->ip()));
        });

        RateLimiter::for('csp-report', fn (Request $request): Limit => $this->limit(Limit::perMinute(30)->by('ip:'.$request->ip())));
    }

    /**
     * Answers in the words of ui-copy.md, with the wait in whole minutes.
     */
    private function limit(Limit $limit): Limit
    {
        return $limit->response(function (Request $request, array $headers): Response {
            $seconds = is_numeric($headers['Retry-After'] ?? null) ? (int) $headers['Retry-After'] : 60;
            $message = trans_choice('core.errors.too_many_tries', max(1, (int) ceil($seconds / 60)));

            return $request->expectsJson()
                ? response()->json(['message' => $message], 429, $headers)
                : response($message, 429, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
        });
    }
}
