<?php

declare(strict_types=1);

use Modules\Core\Http\Middleware\HorizonCspNonce;

/*
 * Queue workers (docs/ARCHITECTURE.md §8). Queues in priority order: critical,
 * default, messages, bulk. The dashboard is at /admin/horizon for staff with
 * core.health.view (App\Providers\HorizonServiceProvider).
 */
return [

    'name' => null,

    'domain' => null,

    'path' => 'admin/horizon',

    'use' => 'default',

    // Neutral, like every other prefix (AGENTS.md rule 2).
    'prefix' => 'app_horizon:',

    // web brings the session, CSRF and the security headers; the nonce lets Horizon's inline assets run under the CSP.
    'middleware' => ['web', 'admin-ip', HorizonCspNonce::class],

    'waits' => [
        'redis:critical' => 30,
        'redis:default' => 60,
        'redis:messages' => 120,
        'redis:bulk' => 600,
    ],

    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 60,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    'silenced' => [],

    'silenced_tags' => [],

    'metrics' => [
        'trim_snapshots' => [
            'job' => 24,
            'queue' => 24,
        ],
    ],

    'fast_termination' => false,

    'memory_limit' => 64,

    'defaults' => [
        'supervisor-1' => [
            'connection' => 'redis',
            'queue' => ['critical', 'default', 'messages', 'bulk'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'minProcesses' => 1,
            'maxProcesses' => 2,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 128,
            'tries' => 1,
            'timeout' => 60,
            'nice' => 0,
        ],
    ],

    'environments' => [
        'production' => [
            'supervisor-1' => [
                'maxProcesses' => 6,
                'balanceMaxShift' => 1,
                'balanceCooldown' => 3,
            ],
        ],

        'local' => [
            'supervisor-1' => [
                'maxProcesses' => 2,
            ],
        ],
    ],

    'watch' => [
        'app',
        'bootstrap',
        'config/**/*.php',
        'database/**/*.php',
        'modules',
        'resources/**/*.php',
        'routes',
        'composer.lock',
        'composer.json',
        '.env',
    ],
];
