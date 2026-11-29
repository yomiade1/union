<?php

declare(strict_types=1);

namespace Modules\Messaging;

use Illuminate\Support\ServiceProvider;
use Modules\Messaging\Console\SmsFakeOutboxCommand;
use Modules\Messaging\Health\SmsCheck;
use Modules\Messaging\Sms\Drivers\FakeSmsDriver;
use Modules\Messaging\Sms\SmsManager;
use Modules\Messaging\Sms\SmsSender;

/**
 * Bindings for the Messaging module. Routes, views, translations, listeners
 * and scheduled jobs are wired from module.php, not here.
 */
final class MessagingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SmsManager::class);
        $this->app->singleton(SmsSender::class);
        $this->app->singleton(FakeSmsDriver::class);
        // System → Health runs every check tagged health.checks after its own list.
        $this->app->tag([SmsCheck::class], 'health.checks');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SmsFakeOutboxCommand::class]);
        }
    }
}
