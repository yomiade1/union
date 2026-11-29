<?php

declare(strict_types=1);

use App\Support\Phone\PhoneNumber;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Modules\Core\Actions\UpdateSetting;
use Modules\Identity\Actions\CheckSignInCode;
use Modules\Identity\Actions\RequestSignInCode;
use Modules\Identity\Codes\CodeChannel;
use Modules\Identity\Codes\CodeCheckFailed;
use Modules\Identity\Codes\CodeFailure;
use Modules\Identity\Codes\CodeRefusal;
use Modules\Identity\Codes\CodeRequestRefused;
use Modules\Identity\Codes\IssuedCode;
use Modules\Identity\Codes\WhatsAppCodeSender;
use Modules\Identity\Models\SignInCode;
use Modules\Identity\Models\User;
use Modules\Messaging\Jobs\SendSms;
use Modules\Messaging\Sms\SmsMessage;

const CODE_PHONE = '0803 412 7756';
const CODE_E164 = '+2348034127756';

function requestCode(string $phone = CODE_PHONE, string $ip = '102.89.34.10', CodeChannel $channel = CodeChannel::Sms): IssuedCode
{
    return app(RequestSignInCode::class)->handle(PhoneNumber::parse($phone), $ip, $channel, 'en');
}

function refusal(Closure $request): CodeRequestRefused
{
    try {
        $request();
    } catch (CodeRequestRefused $e) {
        return $e;
    }

    throw new RuntimeException('The request was not refused.');
}

/** The code in the last text message sent. */
function lastCode(): string
{
    $sent = test()->fakeSms()->sent();
    $last = end($sent);
    expect($last)->toBeInstanceOf(SmsMessage::class);
    preg_match('/your code is (\d+)\./', $last->text, $matches);

    return $matches[1] ?? throw new RuntimeException('No code in the message.');
}

beforeEach(function () {
    app(UpdateSetting::class)->handle('system', 'brand.name', 'Lagos Market Workers');
});

it('sends one text message with the brand name, the code and the never-call line', function () {
    $issued = requestCode();

    $this->fakeSms()->assertSentCount(1);
    $this->fakeSms()->assertSentTo(CODE_E164, fn (SmsMessage $message): bool => str_starts_with($message->text, 'Lagos Market Workers: your code is ')
        && str_contains($message->text, 'It expires in 10 minutes.')
        && str_contains($message->text, 'We will never call to ask for this code.'));

    expect(lastCode())->toMatch('/^\d{6}$/')
        ->and($issued->channel)->toBe(CodeChannel::Sms)
        ->and($issued->expiresAt->diffInMinutes(now()->addMinutes(10)))->toBeLessThan(1)
        ->and($issued->resendAt->diffInSeconds(now()->addSeconds(60)))->toBeLessThan(2);

    $row = SignInCode::query()->sole();
    expect($row->ulid)->toBe($issued->ulid)
        ->and($row->phone_hash)->toBe(PhoneNumber::parse(CODE_PHONE)->hash())
        ->and($row->channel)->toBe(CodeChannel::Sms)
        ->and($row->attempts)->toBe(0)
        ->and($row->ip)->toBe('102.89.34.10');
});

it('stores a hash, not the code', function () {
    requestCode();
    $code = lastCode();

    $row = SignInCode::query()->sole();
    expect($row->code_hash)->not->toBe($code)
        ->and($row->code_hash)->toHaveLength(64)
        ->and(json_encode($row->getAttributes()))->not->toContain('"'.$code.'"');
});

it('uses the code length setting', function () {
    app(UpdateSetting::class)->handle('system', 'identity.code_length', 8);
    requestCode();

    expect(lastCode())->toMatch('/^\d{8}$/');
});

it('refuses a resend within 60 seconds and says how long to wait', function () {
    requestCode();
    $this->travel(20)->seconds();

    $refused = refusal(fn () => requestCode());

    expect($refused->reason)->toBe(CodeRefusal::ResendTooSoon)
        ->and($refused->retryAfter)->toBe(40);
    $this->fakeSms()->assertSentCount(1);
    expect(SignInCode::query()->count())->toBe(1);
});

it('sends a new code after 60 seconds, and the old one no longer works', function () {
    requestCode();
    $old = lastCode();
    $this->travel(61)->seconds();

    requestCode();
    $new = lastCode();
    $this->fakeSms()->assertSentCount(2);

    $check = fn (string $code) => app(CheckSignInCode::class)->handle(PhoneNumber::parse(CODE_PHONE), $code, '102.89.34.10', 'en');
    if ($old !== $new) {
        expect(fn () => $check($old))->toThrow(CodeCheckFailed::class);
    }
    expect($check($new))->toBeInstanceOf(User::class);
});

it('stops at the daily cap per phone', function () {
    app(UpdateSetting::class)->handle('system', 'identity.code.daily_cap_per_phone', 3);
    foreach (range(1, 3) as $try) {
        requestCode(ip: '102.89.34.'.$try);
        $this->travel(61)->seconds();
    }

    expect(refusal(fn () => requestCode(ip: '41.58.1.1'))->reason)->toBe(CodeRefusal::DailyCapPhone);

    $this->travel(1)->days();
    requestCode(ip: '41.58.1.1');
    $this->fakeSms()->assertSentCount(4);
});

it('stops at the hourly cap per IP address', function () {
    app(UpdateSetting::class)->handle('system', 'identity.code.per_ip_per_hour', 2);
    requestCode('0803 412 7756');
    requestCode('0803 412 7757');

    $refused = refusal(fn () => requestCode('0803 412 7758'));
    expect($refused->reason)->toBe(CodeRefusal::IpLimited)
        ->and($refused->retryAfter)->toBeGreaterThan(3500);

    // Another IP address is not affected.
    requestCode('0803 412 7758', '41.58.1.1');
    $this->fakeSms()->assertSentCount(3);
});

it('makes two IP addresses in one /24 share the range cap', function () {
    app(UpdateSetting::class)->handle('system', 'identity.code.per_ip_range_per_day', 2);
    requestCode('0803 412 7756', '102.89.34.10');
    requestCode('0803 412 7757', '102.89.34.11');

    expect(refusal(fn () => requestCode('0803 412 7758', '102.89.34.200'))->reason)->toBe(CodeRefusal::RangeLimited);
    requestCode('0803 412 7758', '102.89.35.10');
    $this->fakeSms()->assertSentCount(3);
});

it('does not use up the allowance on refused requests', function () {
    app(UpdateSetting::class)->handle('system', 'identity.code.per_ip_per_hour', 1);
    refusal(fn () => requestCode('+447400123456'));
    refusal(fn () => requestCode('0201 234 5678'));

    requestCode();
    $this->fakeSms()->assertSentCount(1);
});

it('refuses a number outside the allowed regions', function () {
    expect(refusal(fn () => requestCode('+447400123456'))->reason)->toBe(CodeRefusal::RegionNotAllowed);

    app(UpdateSetting::class)->handle('system', 'identity.code.allowed_regions', ['NG', 'GB']);
    requestCode('+447400123456');
    $this->fakeSms()->assertSentCount(1);
});

it('refuses a landline', function () {
    expect(refusal(fn () => requestCode('0201 234 5678'))->reason)->toBe(CodeRefusal::NotMobile);
    $this->fakeSms()->assertNothingSent();
});

it('refuses when text messages cannot be sent, and stores nothing', function () {
    app(UpdateSetting::class)->handle('system', 'messaging.sms.daily_cap', 1);
    app(Modules\Messaging\Sms\SmsSender::class)->send('+2348034127799', 'Other');

    expect(refusal(fn () => requestCode())->reason)->toBe(CodeRefusal::SmsUnavailable)
        ->and(SignInCode::query()->count())->toBe(0);
});

it('refuses WhatsApp by default', function () {
    expect(refusal(fn () => requestCode(channel: CodeChannel::WhatsApp))->reason)->toBe(CodeRefusal::ChannelUnavailable);

    app(UpdateSetting::class)->handle('system', 'identity.code.whatsapp_enabled', true);
    expect(refusal(fn () => requestCode(channel: CodeChannel::WhatsApp))->reason)->toBe(CodeRefusal::ChannelUnavailable)
        ->and(SignInCode::query()->count())->toBe(0);
});

it('sends through the WhatsApp sender when one is bound and the setting is on', function () {
    $sender = new class implements WhatsAppCodeSender
    {
        /** @var list<array{string, string, string}> */
        public array $sent = [];

        public function available(): bool
        {
            return true;
        }

        public function send(string $toE164, string $code, string $locale): bool
        {
            $this->sent[] = [$toE164, $code, $locale];

            return true;
        }
    };
    app()->instance(WhatsAppCodeSender::class, $sender);
    app(UpdateSetting::class)->handle('system', 'identity.code.whatsapp_enabled', true);

    $issued = requestCode(channel: CodeChannel::WhatsApp);

    expect($issued->channel)->toBe(CodeChannel::WhatsApp)
        ->and(SignInCode::query()->sole()->channel)->toBe(CodeChannel::WhatsApp)
        ->and($sender->sent)->toHaveCount(1)
        ->and($sender->sent[0][0])->toBe(CODE_E164)
        ->and($sender->sent[0][1])->toMatch('/^\d{6}$/');
    $this->fakeSms()->assertNothingSent();
});

it('links a known phone to its user, and answers the same for an unknown one', function () {
    $member = User::factory()->member()->create();
    $member->setPhone(PhoneNumber::parse(CODE_PHONE));
    $member->save();

    $known = requestCode(CODE_PHONE);
    $unknown = requestCode('0803 412 7757');

    expect(SignInCode::query()->where('ulid', $known->ulid)->value('user_id'))->toBe($member->id)
        ->and(SignInCode::query()->where('ulid', $unknown->ulid)->value('user_id'))->toBeNull()
        ->and(array_keys(get_object_vars($known)))->toBe(array_keys(get_object_vars($unknown)))
        ->and($known->channel)->toBe($unknown->channel);
    $this->fakeSms()->assertSentCount(2);
});

it('pushes the text message on the critical queue', function () {
    Queue::fake();

    requestCode();

    Queue::assertPushedOn('critical', SendSms::class, fn (SendSms $job): bool => $job->to === CODE_E164);
});

it('writes no log line that holds the code', function () {
    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$lines): void {
        $lines[] = $event->message.' '.json_encode($event->context);
    });

    requestCode();
    $code = lastCode();
    try {
        app(CheckSignInCode::class)->handle(PhoneNumber::parse(CODE_PHONE), $code === '000000' ? '111111' : '000000', '102.89.34.10', 'en');
    } catch (CodeCheckFailed $e) {
        expect($e->reason)->toBe(CodeFailure::Wrong);
    }
    app(CheckSignInCode::class)->handle(PhoneNumber::parse(CODE_PHONE), $code, '102.89.34.10', 'en');

    expect($lines)->not->toBeEmpty();
    foreach ($lines as $line) {
        expect($line)->not->toContain($code);
    }
});
