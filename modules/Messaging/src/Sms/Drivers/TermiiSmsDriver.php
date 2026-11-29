<?php

declare(strict_types=1);

namespace Modules\Messaging\Sms\Drivers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Modules\Core\Health\HealthResult;
use Modules\Messaging\Sms\SmsDeliveryReport;
use Modules\Messaging\Sms\SmsDriver;
use Modules\Messaging\Sms\SmsMessage;
use Modules\Messaging\Sms\SmsResult;
use Modules\Messaging\Sms\SmsRoute;

/**
 * Termii's JSON messaging API (developers.termii.com): POST /api/sms/send,
 * GET /api/get-balance, and event reports signed with HMAC SHA512 of the body
 * in X-Termii-Signature. Settings: messaging.sms.sender_id and messaging.sms.termii.*.
 * No retries here: the SendSms job retries timeouts and 5xx. Response bodies are never logged.
 */
final class TermiiSmsDriver implements SmsDriver
{
    public const string SIGNATURE_HEADER = 'X-Termii-Signature';

    public function name(): string
    {
        return 'termii';
    }

    public function send(SmsMessage $message): SmsResult
    {
        $apiKey = $this->apiKey();
        $senderId = $this->senderId();
        if ($apiKey === null || $senderId === null) {
            return SmsResult::failed('not_configured');
        }

        try {
            $response = $this->http()->post($this->url('/api/sms/send'), [
                'api_key' => $apiKey,
                'to' => ltrim($message->to, '+'),
                'from' => $senderId,
                'sms' => $message->text,
                'type' => 'plain',
                // dnd is Termii's route for transactional messages (it reaches DND numbers).
                'channel' => $message->route === SmsRoute::Transactional ? 'dnd' : 'generic',
            ]);
        } catch (ConnectionException) {
            return SmsResult::failed('timeout');
        }

        if ($response->serverError()) {
            return SmsResult::failed('http_5xx');
        }
        if ($response->status() !== 200) {
            return SmsResult::failed('http_'.$response->status());
        }

        $ref = $response->json('message_id_str') ?? $response->json('message_id');
        if (! is_string($ref) && ! is_int($ref)) {
            return SmsResult::failed('no_message_id');
        }

        return SmsResult::sent((string) $ref);
    }

    public function parseDeliveryReport(Request $request): ?SmsDeliveryReport
    {
        $secret = $this->stringSetting('messaging.sms.termii.secret_key');
        $signature = $request->header(self::SIGNATURE_HEADER);
        if ($secret === null || ! is_string($signature) || $signature === '') {
            return null;
        }

        $body = $request->getContent();
        if (! hash_equals(hash_hmac('sha512', $body, $secret), strtolower($signature))) {
            return null;
        }

        $data = json_decode($body, true);
        if (! is_array($data)) {
            return null;
        }
        $ref = $data['message_id'] ?? null;
        $status = $data['status'] ?? null;
        if ((! is_string($ref) && ! is_int($ref)) || (string) $ref === '' || ! is_string($status)) {
            return null;
        }

        return new SmsDeliveryReport((string) $ref, self::status($status));
    }

    public function health(): HealthResult
    {
        $apiKey = $this->apiKey();
        if ($apiKey === null || $this->senderId() === null) {
            return HealthResult::failed('messaging.health.sms.not_configured');
        }

        try {
            $response = $this->http()->get($this->url('/api/get-balance'), ['api_key' => $apiKey]);
        } catch (ConnectionException) {
            return HealthResult::failed('messaging.health.sms.unreachable');
        }

        if ($response->status() === 401) {
            return HealthResult::failed('messaging.health.sms.rejected');
        }
        if ($response->status() !== 200) {
            return HealthResult::failed('messaging.health.sms.unreachable');
        }

        $balance = $response->json('balance');
        $currency = $response->json('currency');

        return HealthResult::ok('messaging.health.sms.ok', [
            'balance' => is_int($balance) || is_float($balance) ? $balance : null,
            'currency' => is_string($currency) ? $currency : '',
        ]);
    }

    /**
     * Termii's report status (DELIVERED, Message Failed, Rejected, Expired, DND Active on Phone Number, ...)
     * as delivered, failed or unknown.
     */
    public static function status(string $status): string
    {
        $status = strtolower(trim($status));

        return match (true) {
            $status === 'delivered' => SmsDeliveryReport::DELIVERED,
            str_contains($status, 'failed'), str_contains($status, 'rejected'), str_contains($status, 'expired'),
            str_contains($status, 'dnd active') => SmsDeliveryReport::FAILED,
            default => SmsDeliveryReport::UNKNOWN,
        };
    }

    private function http(): PendingRequest
    {
        $timeout = setting('messaging.sms.timeout_seconds');
        $timeout = is_int($timeout) ? $timeout : 5;

        return Http::acceptJson()->asJson()->timeout($timeout)->connectTimeout($timeout);
    }

    private function url(string $path): string
    {
        return rtrim((string) $this->stringSetting('messaging.sms.termii.base_url'), '/').$path;
    }

    private function apiKey(): ?string
    {
        return $this->stringSetting('messaging.sms.termii.api_key');
    }

    private function senderId(): ?string
    {
        return $this->stringSetting('messaging.sms.sender_id');
    }

    private function stringSetting(string $key): ?string
    {
        $value = setting($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
