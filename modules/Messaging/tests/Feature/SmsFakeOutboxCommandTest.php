<?php

declare(strict_types=1);

use Modules\Messaging\Sms\SmsSender;

it('prints the fake outbox in local', function () {
    $this->app->detectEnvironment(fn (): string => 'local');

    try {
        app(SmsSender::class)->send('+2348034127756', 'Your code is 123456');

        $this->artisan('sms:fake-outbox')
            ->expectsOutputToContain('+234803****756  Your code is 123456')
            ->assertExitCode(0);
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});

it('exits 1 in production', function () {
    $this->app->detectEnvironment(fn (): string => 'production');

    try {
        $this->artisan('sms:fake-outbox')->expectsOutput('Only in local')->assertExitCode(1);
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});
