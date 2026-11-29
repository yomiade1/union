<?php

declare(strict_types=1);

namespace Modules\Members;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Members\Http\Middleware\EnsureJoined;
use Modules\Members\Http\Middleware\EnsureVerified;
use Modules\Members\Matching\DatabaseMatchSource;
use Modules\Members\Matching\MatchSource;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberList;
use Modules\Members\Policies\MemberListPolicy;
use Modules\Members\Policies\MemberPolicy;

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
    }

    public function boot(): void
    {
        Gate::policy(Member::class, MemberPolicy::class);
        Gate::policy(MemberList::class, MemberListPolicy::class);

        // Appended per member route, never to the member-app group (docs/ARCHITECTURE.md §2).
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('member.joined', EnsureJoined::class);
        $router->aliasMiddleware('member.verified', EnsureVerified::class);

        // x-members::* components (member card).
        Blade::anonymousComponentPath(dirname(__DIR__).'/resources/views/components', 'members');
    }
}
