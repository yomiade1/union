<?php

declare(strict_types=1);

namespace Modules\Members;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Members\Matching\DatabaseMatchSource;
use Modules\Members\Matching\MatchSource;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberList;
use Modules\Members\Policies\MemberListPolicy;
use Modules\Members\Policies\MemberPolicy;

/**
 * Bindings for the Members module. Routes, views, translations, listeners
 * and scheduled jobs are wired from module.php, not here.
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
    }
}
