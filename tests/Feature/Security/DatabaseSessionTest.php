<?php

declare(strict_types=1);

use App\Support\Session\DatabaseSessionHandler;
use Illuminate\Support\Facades\DB;

it('stores the browser User-Agent header as ua in database sessions', function () {
    config(['session.driver' => 'database']);
    $this->app->instance('request', request()->duplicate(server: ['HTTP_USER_AGENT' => 'Test browser 1.0']));

    $handler = app('session')->driver('database')->getHandler();
    expect($handler)->toBeInstanceOf(DatabaseSessionHandler::class);

    $handler->write('session-id-1', 'payload');

    expect(DB::table('sessions')->where('id', 'session-id-1')->value('ua'))->toBe('Test browser 1.0');
});
