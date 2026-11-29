<?php

declare(strict_types=1);

return [
    'module' => [
        'label' => 'Messages',
    ],

    'settings' => [
        'messaging_sms_driver' => 'Text message provider',
        'messaging_sms_sender_id' => 'Sender name',
        'messaging_sms_termii_base_url' => 'Termii address',
        'messaging_sms_termii_api_key' => 'Termii API key',
        'messaging_sms_termii_secret_key' => 'Termii secret key',
        'messaging_sms_timeout_seconds' => 'Seconds to wait for the provider',
        'messaging_sms_daily_cap' => 'Most text messages a day',
        'help' => [
            'sender_id' => 'The name people see as the sender. 3 to 11 letters, numbers or spaces. Your provider must approve it first.',
            'termii_base_url' => 'Copy this from your Termii dashboard.',
            'termii_secret_key' => 'Used to check delivery reports come from Termii.',
            'daily_cap' => 'When this many have gone out today, we stop sending until midnight. This protects you from large bills.',
        ],
    ],

    'health' => [
        'sms' => [
            'fake' => 'Test driver: text messages are not sent',
            'ok' => 'Text messages are working. Balance: :balance :currency',
            'not_configured' => 'Text messages are not set up',
            'rejected' => 'The provider refused the API key',
            'unreachable' => 'We cannot reach the text message provider',
        ],
    ],
];
