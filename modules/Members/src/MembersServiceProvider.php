<?php

declare(strict_types=1);

namespace Modules\Members;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Modules\Members\Contracts\DealsSurface;
use Modules\Members\Http\Middleware\EnsureJoined;
use Modules\Members\Http\Middleware\EnsureVerified;
use Modules\Members\Matching\DatabaseMatchSource;
use Modules\Members\Matching\MatchSource;
use Modules\Members\Models\DataRequest;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberList;
use Modules\Members\Policies\DataRequestPolicy;
use Modules\Members\Policies\DependantPolicy;
use Modules\Members\Policies\MemberListPolicy;
use Modules\Members\Policies\MemberPolicy;
use Modules\Members\Savings\NoSavingsYet;
use Modules\Members\Savings\SavingsSource;
use Modules\Members\Support\NoDealsYet;

/**
 * Bindings, middleware aliases and the x-members component path for the Members
 * module. Routes, views, translations, listeners and scheduled jobs are wired
 * from module.php, not here.
 */
final class MembersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MatchSource::class, DatabaseMatchSource::class);
        // Zero figures until M6 binds a source that reads orders and redemptions.
        $this->app->bind(SavingsSource::class, NoSavingsYet::class);
        // The M3 placeholders until Offers binds its deals (S5.10, ADR-044).
        $this->app->bindIf(DealsSurface::class, NoDealsYet::class);
    }

    public function boot(): void
    {
        Gate::policy(Member::class, MemberPolicy::class);
        Gate::policy(MemberList::class, MemberListPolicy::class);
        Gate::policy(Dependant::class, DependantPolicy::class);
        Gate::policy(DataRequest::class, DataRequestPolicy::class);

        // Appended per member route, never to the member-app group (docs/ARCHITECTURE.md §2).
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('member.joined', EnsureJoined::class);
        $router->aliasMiddleware('member.verified', EnsureVerified::class);

        // Invite links (S3.19): 30 a minute per address.
        RateLimiter::for('referral-open', fn (Request $request): Limit => Limit::perMinute(30)->by('ip:'.$request->ip()));

        // x-members::* components (member card).
        Blade::anonymousComponentPath(dirname(__DIR__).'/resources/views/components', 'members');
    }
}
