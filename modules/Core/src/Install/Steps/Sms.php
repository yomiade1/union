<?php

declare(strict_types=1);

namespace Modules\Core\Install\Steps;

use App\Support\Phone\PhoneNumber;
use App\Support\Settings\InvalidSettingValue;
use Illuminate\Contracts\Session\Session;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Core\Actions\UpdateSetting;
use Modules\Messaging\Health\SmsCheck;
use Modules\Messaging\Settings\Schema as MessagingSchema;
use Modules\Messaging\Sms\SmsCapReached;
use Modules\Messaging\Sms\SmsNotConfigured;
use Modules\Messaging\Sms\SmsResult;
use Modules\Messaging\Sms\SmsSender;

/**
 * Step 6: the text message provider (Termii, or set up later) and a test
 * message to a number the owner types. The API key is saved as an encrypted
 * setting at once and never kept in the session or the form. The owner says
 * whether the test came, or skips with a warning that stays on the health page.
 */
final readonly class Sms
{
    public const array PROVIDERS = ['termii', 'later'];

    /** Test sends allowed in one installer session. */
    public const int MAX_TESTS = 3;

    /** The error of the SmsResult sendTest() returns once MAX_TESTS is used up. */
    public const string TEST_LIMIT = 'test_limit';

    /** Inside the installer's own session key, so it ends with the installer session. */
    public const string TESTS_KEY = 'core.install.sms_tests';

    /** Form field => setting key. */
    public const array FIELDS = [
        'api_key' => 'messaging.sms.termii.api_key',
        'sender_id' => 'messaging.sms.sender_id',
        'base_url' => 'messaging.sms.termii.base_url',
    ];

    public function __construct(
        private UpdateSetting $update,
        private ValidationFactory $validation,
        private ConnectionResolverInterface $db,
        private SmsSender $sender,
        private SmsCheck $health,
        private Session $session,
    ) {}

    /**
     * @return array{provider: string, sender_id: ?string, base_url: string, api_key_set: bool}
     */
    public function describe(): array
    {
        $driver = setting('messaging.sms.driver');
        $senderId = setting('messaging.sms.sender_id');
        $baseUrl = setting('messaging.sms.termii.base_url');
        $apiKey = setting('messaging.sms.termii.api_key');

        return [
            'provider' => is_string($driver) ? $driver : 'fake',
            'sender_id' => is_string($senderId) && $senderId !== '' ? $senderId : null,
            'base_url' => is_string($baseUrl) ? $baseUrl : '',
            'api_key_set' => is_string($apiKey) && $apiKey !== '',
        ];
    }

    /**
     * @throws ValidationException
     */
    public function save(string $provider, ?string $apiKey, ?string $senderId, ?string $baseUrl): void
    {
        $input = [
            'provider' => $provider,
            'api_key' => trim((string) $apiKey),
            'sender_id' => trim((string) $senderId),
            'base_url' => trim((string) $baseUrl),
        ];
        $termii = $provider === 'termii';

        $this->validation->make($input, [
            'provider' => ['required', Rule::in(self::PROVIDERS)],
            'api_key' => [Rule::requiredIf($termii && ! $this->describe()['api_key_set']), 'nullable', 'string', 'max:255'],
            'sender_id' => [Rule::requiredIf($termii), 'nullable', 'string', 'regex:'.MessagingSchema::SENDER_ID_PATTERN],
            'base_url' => [Rule::requiredIf($termii), 'nullable', 'url:https', 'max:255'],
        ], [
            'sender_id.regex' => __('core.install.sms.sender_id_rule'),
        ], [
            'provider' => __('core.install.sms.provider'),
            'api_key' => __('core.install.sms.api_key'),
            'sender_id' => __('core.install.sms.sender_id'),
            'base_url' => __('core.install.sms.base_url'),
        ])->validate();

        try {
            $this->db->connection()->transaction(function () use ($input, $termii): void {
                if (! $termii) {
                    $this->update->handle('installer', 'messaging.sms.driver', 'fake');
                    $this->update->handle('installer', 'messaging.sms.test_skipped', true);

                    return;
                }

                foreach (self::FIELDS as $field => $key) {
                    if ($input[$field] !== '') {
                        $this->update->handle('installer', $key, $input[$field]);
                    }
                }
                $this->update->handle('installer', 'messaging.sms.driver', 'termii');
            });
        } catch (InvalidSettingValue $e) {
            $field = array_search($e->key, self::FIELDS, true);
            throw ValidationException::withMessages([is_string($field) ? $field : 'provider' => $e->messages]);
        }

        $this->health->forget();
    }

    /**
     * Sends the test message now (not queued). At most MAX_TESTS per installer session.
     */
    public function sendTest(PhoneNumber $to): SmsResult
    {
        $sent = $this->session->get(self::TESTS_KEY, 0);
        $sent = is_int($sent) ? $sent : self::MAX_TESTS;
        if ($sent >= self::MAX_TESTS) {
            return SmsResult::failed(self::TEST_LIMIT);
        }
        $this->session->put(self::TESTS_KEY, $sent + 1);

        try {
            return $this->sender->send($to->e164(), __('messaging.sms.test'));
        } catch (SmsNotConfigured) {
            return SmsResult::failed('not_configured');
        } catch (SmsCapReached) {
            return SmsResult::failed('cap_reached');
        }
    }

    /** "Yes, it came" clears the health warning; "Skip for now" keeps it. */
    public function confirm(bool $received): void
    {
        $this->update->handle('installer', 'messaging.sms.test_skipped', ! $received);
    }
}
