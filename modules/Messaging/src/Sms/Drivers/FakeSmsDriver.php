<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms\Drivers;

use App\Support\Security\Mask;
use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Core\Health\HealthResult;
use Modules\Messaging\Sms\SmsDeliveryReport;
use Modules\Messaging\Sms\SmsDriver;
use Modules\Messaging\Sms\SmsMessage;
use Modules\Messaging\Sms\SmsResult;
use PHPUnit\Framework\Assert;

/**
 * Records messages instead of sending them. Outside tests it also keeps the last
 * 20 in the cache for an hour, so a developer can read a sign-in code with
 * sms:fake-outbox. Refused in production by SmsManager.
 */
final class FakeSmsDriver implements SmsDriver
{
    public const string OUTBOX_KEY = 'messaging:sms:fake_outbox';

    public const int OUTBOX_SIZE = 20;

    /** @var list<SmsMessage> */
    private array $sent = [];

    /** @var list<string> */
    private array $failures = [];

    public function __construct(private readonly Cache $cache, private readonly Application $app) {}

    public function name(): string
    {
        return 'fake';
    }

    public function send(SmsMessage $message): SmsResult
    {
        $failure = array_shift($this->failures);
        if ($failure !== null) {
            return SmsResult::failed($failure);
        }

        $this->sent[] = $message;

        if (! $this->app->runningUnitTests()) {
            $outbox = $this->outbox();
            $outbox[] = ['at' => Carbon::now()->toIso8601String(), 'to' => $message->to, 'text' => $message->text];
            $this->cache->put(self::OUTBOX_KEY, array_slice($outbox, -self::OUTBOX_SIZE), Carbon::now()->addHour());
        }

        return SmsResult::sent('fake-'.Str::lower((string) Str::ulid()));
    }

    public function parseDeliveryReport(Request $request): ?SmsDeliveryReport
    {
        $ref = $request->input('message_id');
        $status = $request->input('status');
        if (! is_string($ref) || $ref === '' || ! in_array($status, [SmsDeliveryReport::DELIVERED, SmsDeliveryReport::FAILED], true)) {
            return null;
        }

        return new SmsDeliveryReport($ref, $status);
    }

    public function health(): HealthResult
    {
        return $this->app->isProduction()
            ? HealthResult::failed('messaging.health.sms.not_configured')
            : HealthResult::ok('messaging.health.sms.fake');
    }

    /**
     * Makes the next send return sent=false with this error.
     */
    public function failNext(string $error = 'fake'): void
    {
        $this->failures[] = $error;
    }

    /**
     * @return list<SmsMessage>
     */
    public function sent(): array
    {
        return $this->sent;
    }

    /**
     * Messages kept for sms:fake-outbox, oldest first.
     *
     * @return list<array{at: string, to: string, text: string}>
     */
    public function outbox(): array
    {
        $outbox = $this->cache->get(self::OUTBOX_KEY);

        return is_array($outbox) ? array_values($outbox) : [];
    }

    /**
     * @param  (Closure(SmsMessage): bool)|null  $check
     */
    public function assertSentTo(string $e164, ?Closure $check = null): void
    {
        $matching = array_filter($this->sent, fn (SmsMessage $message): bool => $message->to === $e164 && ($check === null || $check($message)));

        Assert::assertNotEmpty($matching, 'No matching text message was sent to '.Mask::phone($e164).'.');
    }

    public function assertNothingSent(): void
    {
        Assert::assertSame([], $this->sent, 'Text messages were sent.');
    }

    public function assertSentCount(int $count): void
    {
        Assert::assertCount($count, $this->sent, "Expected {$count} text messages to be sent.");
    }
}
