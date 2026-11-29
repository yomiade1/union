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
        'messaging_sms_test_skipped' => 'Test text message skipped at setup',
        'help' => [
            'sender_id' => 'The name people see as the sender. 3 to 11 letters, numbers or spaces. Your provider must approve it first.',
            'termii_base_url' => 'Copy this from your Termii dashboard.',
            'termii_secret_key' => 'Used to check delivery reports come from Termii.',
            'daily_cap' => 'When this many have gone out today, we stop sending until midnight. This protects you from large bills.',
            'test_skipped' => 'On while nobody has confirmed a test text message. System → Health shows a warning until you turn it off.',
        ],
    ],

    'sms' => [
        'test' => ':brand: this is a test message. Text messages are set up.',
    ],

    'health' => [
        'sms' => [
            'fake' => 'Test driver: text messages are not sent',
            'ok' => 'Text messages are working. Balance: :balance :currency',
            'not_configured' => 'Text messages are not set up. Members cannot sign in until you set them up in Settings → Messaging.',
            'rejected' => 'The provider refused the API key',
            'unreachable' => 'We cannot reach the text message provider',
            'unconfirmed' => 'Text messages are set up, but nobody confirmed the test message at setup. Send one to check, then turn off "Test text message skipped at setup" in Settings → Messaging.',
            'cap_reached' => "Today's limit of :cap text messages has been reached. No more go out until midnight.",
        ],
    ],

    'notifications' => [
        'cap_reached' => [
            'subject' => 'Text messages stopped for today',
            'intro' => "Today's limit of :cap text messages has been reached. No more text messages go out until midnight, so members cannot get sign-in codes.",
            'next' => 'If this is expected, raise the limit in Settings → Messaging. If not, check for unusual sign-in requests.',
            'action' => 'See system health',
        ],
    ],
];
