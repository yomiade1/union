<?php

declare(strict_types=1);

return [
    'module' => [
        'label' => 'Member app',
    ],

    'tabs' => [
        'home' => 'Home',
        'deals' => 'Deals',
        'card' => 'Card',
        'wallet' => 'Wallet',
        'me' => 'Me',
    ],

    'welcome' => [
        'short_title' => 'Welcome',
        'title' => 'Union members save more, every day.',
        'body' => 'Cheaper airtime, medicine, food and transport. Free for members of partner unions.',
        'fact_bills' => 'Airtime, data and bills for less',
        'fact_deals' => 'Deals at shops near you',
        'fact_group' => 'Buy together, pay less',
        'language' => 'Choose your language',
        'change_language' => 'Change language',
        'start' => 'Get started',
        'have_account' => 'I already have an account',
    ],

    'permissions' => [
        'settings_manage' => 'change member settings',
        'data_requests_manage' => 'handle members\' data requests',
        'members_view' => 'see members',
        'approvals_manage' => 'approve and reject members',
        'lists_manage' => 'upload member lists',
    ],

    'settings' => [
        'members_recheck_months' => 'Months between membership re-checks (0 for never)',
        'members_retired_access' => 'Retired members keep member access',
    ],

    'union' => [
        'title' => 'Which union are you in?',
        'search' => 'Search for your union',
        'find' => 'Find',
        'results' => 'Unions that match',
        'choose' => 'This is my union',
        'none' => 'We cannot find a union called “:query”. Check the spelling, or tell us about it below.',
        'chosen' => 'Your union',
        'change' => 'Change union',
        'branch' => 'Your branch',
        'branch_choose' => 'Choose a branch',
        'continue' => 'Continue',
        'meta' => ':state · :count branch|:state · :count branches',
        'national' => 'National',
        'missing' => 'My union is not here',
        'missing_body' => 'Tell us and we\'ll get in touch with them',
        'missing_name' => 'Union name',
        'missing_state' => 'State',
        'missing_state_choose' => 'Choose a state',
        'missing_send' => 'Tell us',
        'missing_thanks' => 'Thanks. We\'ll get in touch with them.',
        'errors' => [
            'pick' => 'Choose your union from the list',
            'branch' => 'Choose your branch',
            'missing_name' => 'Enter the name of your union',
            'missing_name_long' => 'Union name must be 150 characters or fewer',
            'missing_state' => 'Choose a state from the list',
        ],
    ],

    'mail' => [
        'union_suggested' => [
            'subject' => 'A member asked us to add :union',
            'intro' => 'A member could not find their union and told us its name: :union, :state.',
            'intro_no_state' => 'A member could not find their union and told us its name: :union.',
            'outro' => 'We do not share who asked. Get in touch with the union to invite it to apply.',
            'action' => 'Open union applications',
        ],
    ],

    'home' => [
        'hello' => 'Hello, :name',
        'hello_anon' => 'Hello',
        'empty' => 'Your savings show here once you start using deals.',
    ],

    'deals' => [
        'title' => 'Deals',
        'empty' => 'Deals for your union show here soon.',
    ],

    'card' => [
        'title' => 'Your card',
        'empty' => 'Your member card shows here once your union confirms you.',
    ],

    'wallet' => [
        'title' => 'Wallet',
        'empty' => 'Your wallet balance and history show here.',
    ],

    'me' => [
        'title' => 'Me',
        'settings' => 'Settings',
        'language' => 'Language',
        'appearance' => 'Appearance',
        'theme' => [
            'auto' => 'Match my phone',
            'light' => 'Light',
            'dark' => 'Dark',
            'save' => 'Save appearance',
        ],
        'sign_out' => 'Sign out',
    ],
];
