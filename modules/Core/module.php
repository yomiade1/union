<?php

declare(strict_types=1);

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Mail\Events\MessageSending;
use Modules\Core\CoreServiceProvider;
use Modules\Core\Errors\SendErrorDigest;
use Modules\Core\Jobs\QueueHeartbeat;
use Modules\Core\Jobs\SchedulerHeartbeat;
use Modules\Core\Listeners\DiagnoseHealth;
use Modules\Core\Listeners\UseBrandAsMailSender;
use Modules\Core\Media\PurgeExpiredMedia;
use Modules\Core\Panels\Admin\Pages\BrandPage;
use Modules\Core\Panels\Admin\Pages\Dashboard;
use Modules\Core\Panels\Admin\Pages\FeatureFlagsPage;
use Modules\Core\Panels\Admin\Pages\HealthPage;
use Modules\Core\Panels\Admin\Pages\MaintenancePage;
use Modules\Core\Panels\Admin\Pages\ModulesPage;
use Modules\Core\Panels\Admin\Pages\SettingsPage;
use Modules\Core\Panels\Admin\Pages\ThemePage;
use Modules\Core\Panels\Admin\Pages\TranslationsPage;
use Modules\Core\Panels\Admin\Resources\AuditLogResource;
use Modules\Core\Panels\Admin\Resources\SystemErrorsResource;
use Modules\Core\Panels\Admin\Widgets\SystemStatusWidget;
use Modules\Core\Settings\Schema;

return [
    'name' => 'Core',
    'label' => 'core.module.label',
    'version' => '0.1.0',
    'requires' => [],
    'can_disable' => false,
    'providers' => [CoreServiceProvider::class],
    'routes' => ['web' => 'routes/web.php'],
    'panels' => [
        'admin' => [
            Dashboard::class,
            BrandPage::class,
            ThemePage::class,
            SettingsPage::class,
            ModulesPage::class,
            FeatureFlagsPage::class,
            MaintenancePage::class,
            TranslationsPage::class,
            AuditLogResource::class,
            HealthPage::class,
            SystemErrorsResource::class,
        ],
    ],
    'widgets' => ['admin' => [SystemStatusWidget::class]],
    'events' => [
        DiagnosingHealth::class => [DiagnoseHealth::class],
        MessageSending::class => [UseBrandAsMailSender::class],
    ],
    'schedule' => [
        ['job' => SchedulerHeartbeat::class, 'cron' => '* * * * *'],
        ['job' => QueueHeartbeat::class, 'cron' => '* * * * *', 'queues' => QueueHeartbeat::QUEUES],
        ['job' => SendErrorDigest::class, 'cron' => '0 7 * * *', 'timezone' => 'Africa/Lagos'],
        ['command' => 'horizon:snapshot', 'cron' => '*/5 * * * *'],
        ['command' => 'queue:prune-failed --hours=720', 'cron' => '30 3 * * *'],
        ['job' => PurgeExpiredMedia::class, 'cron' => '10 2 * * *', 'timezone' => 'Africa/Lagos'],
    ],
    'settings' => Schema::class,
    'permissions' => [
        'core.admin.access',
        'core.settings.view',
        'core.settings.manage',
        'core.brand.manage',
        'core.theme.manage',
        'core.modules.manage',
        'core.audit.view',
        'core.flags.manage',
        'core.health.view',
        'core.system.manage',
        'core.translations.manage',
        'core.ui.view',
        'core.maintenance.manage',
    ],
    'help_keys' => [
        'core.offline',
        'core.admin.dashboard',
        'core.admin.brand',
        'core.admin.theme',
        'core.admin.ui',
        'core.admin.settings',
        'core.admin.modules',
        'core.admin.flags',
        'core.admin.maintenance',
        'core.admin.audit',
        'core.admin.translations',
        'core.admin.health',
        'core.admin.errors',
        'core.settings.history',
        'core.audit.diff',
        'core.announcement.banner',
        'core.layout.app',
        'core.layout.flow',
        'core.layout.site',
        'core.layout.site_header',
        'core.layout.site_footer',
        'core.layout.auth',
        'core.ui.top_bar',
        'core.install.wizard',
        'core.install.wizard.token',
        'core.install.wizard.environment',
        'core.install.wizard.owner',
        'core.install.wizard.brand',
        'core.install.wizard.mail',
        'core.install.wizard.sms',
        'core.install.wizard.finish',
    ],
];
