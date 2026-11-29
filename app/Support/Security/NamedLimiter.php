<?php

declare(strict_types=1);

namespace App\Support\Security;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\RateLimiting\Unlimited;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Applies a named rate limiter (SecurityServiceProvider) outside route
 * middleware, such as inside a Livewire action. Uses the same keys as the
 * `throttle:<name>` middleware, so both count against one allowance.
 */
final readonly class NamedLimiter
{
    public function __construct(private RateLimiter $limiter) {}

    /**
     * Counts one attempt. Returns null when it is allowed, or the seconds to wait.
     */
    public function attempt(string $name, Request $request): ?int
    {
        $callback = $this->limiter->limiter($name);
        if ($callback === null) {
            throw new LogicException("No rate limiter named [{$name}].");
        }

        $limits = $callback($request);
        if ($limits instanceof Unlimited) {
            return null;
        }

        /** @var list<Limit> $limits */
        $limits = Collection::wrap($limits)->filter(fn (mixed $limit): bool => $limit instanceof Limit)->values()->all();

        foreach ($limits as $limit) {
            $key = hash('md5', $name.$limit->key);
            if ($this->limiter->tooManyAttempts($key, $limit->maxAttempts)) {
                return max(1, $this->limiter->availableIn($key));
            }
        }

        foreach ($limits as $limit) {
            $this->limiter->hit(hash('md5', $name.$limit->key), $limit->decaySeconds);
        }

        return null;
    }
}
