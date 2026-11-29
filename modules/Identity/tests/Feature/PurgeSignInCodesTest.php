<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Facades\Log;
use Modules\Identity\Actions\RequestSignInCode;
use Modules\Identity\Codes\CodeChannel;
use Modules\Identity\Jobs\PurgeSignInCodes;
use Modules\Identity\Models\SignInCode;

it('deletes codes older than 24 hours only, and logs the count', function () {
    $request = fn (string $phone) => app(RequestSignInCode::class)->handle(PhoneNumber::parse($phone), '102.89.34.10', CodeChannel::Sms, 'en');
    $request('0803 412 7756');
    $request('0803 412 7757');
    $this->travel(23)->hours();
    $kept = $request('0803 412 7758');
    $this->travel(1)->hours();
    $this->travel(1)->seconds();
    Log::spy();

    (new PurgeSignInCodes)->handle();

    expect(SignInCode::query()->pluck('ulid')->all())->toBe([$kept->ulid]);
    Log::shouldHaveReceived('info')->with('identity.codes.purged', ['count' => 2])->once();
});

it('runs every hour', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('PurgeSignInCodes');
});
