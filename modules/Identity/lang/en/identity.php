<?php

declare(strict_types=1);

return [
    'module' => [
        'label' => 'Identity',
    ],

    'errors' => [
        'not_allowed' => 'You cannot do this. Ask an owner to give you access.',
        'cannot_grant' => 'You cannot give a role that can do more than you can.',
        'last_owner' => 'Someone must stay an owner. Make another person an owner first.',
        'no_permission' => 'You cannot do this. Ask your union admin if you think you should be able to.',
    ],

    'reauth' => [
        'required' => 'Enter your password again to do this.',
        'label' => 'Your password',
        'help' => 'We ask again before changes like this.',
        'wrong' => 'That password is not right. Nothing was changed.',
    ],

    'signin' => [
        'title' => 'Sign in',
        'heading' => 'Sign in to :brand',
        'locked' => 'This account is locked for a short time after too many wrong passwords. Try again later.',
    ],

    'invitation' => [
        'title' => 'Set your password',
        'heading' => 'Set your password for :brand',
        'intro' => 'Hello :name. Choose a password to finish setting up your account. Next, you will sign in and set up an authenticator app.',
        'email' => 'Email address',
        'password' => 'Password',
        'password_hint' => 'At least 10 characters, with letters and numbers.',
        'password_confirmation' => 'Type the password again',
        'submit' => 'Save password',
        'error_summary' => 'There is a problem',
        'accepted' => 'Your password is saved. Sign in to carry on.',
        'used' => 'This link has already been used. Sign in, or ask for a new invitation.',
        'email_taken' => 'Someone already has an account with this email address.',
    ],

    'mail' => [
        'invited' => [
            'subject' => 'You have been invited to :brand',
            'intro' => 'You have been invited to help run :brand. Set your password to get started.',
            'action' => 'Set your password',
            'expiry' => '{1} This link works for 1 hour.|[2,*] This link works for :hours hours.',
        ],
        'locked' => [
            'subject' => 'Your :brand account is locked for now',
            'intro' => '{1} Someone typed the wrong password for your account too many times. We locked it for 1 minute.|[2,*] Someone typed the wrong password for your account too many times. We locked it for :minutes minutes.',
            'not_you' => 'If this was not you, tell an owner straight away.',
        ],
    ],

    'settings' => [
        'identity_invitation_valid_hours' => 'Hours an invitation link works',
        'identity_signin_max_failures' => 'Wrong passwords before an account is locked',
        'identity_signin_lock_minutes' => 'Minutes an account stays locked',
        'identity_reauth_minutes' => 'Minutes before staff must enter their password again for sensitive changes',
        'identity_member_trusted_days' => 'Days a member stays signed in on a trusted device',
        'identity_device_seen_every_minutes' => 'Minutes between updates of when a device was last used',
        'identity_code_length' => 'Digits in a sign-in code',
        'identity_code_ttl_minutes' => 'Minutes a sign-in code works',
        'identity_code_max_attempts' => 'Wrong tries allowed for one code',
        'identity_code_resend_seconds' => 'Seconds before a new code can be sent',
        'identity_code_daily_cap_per_phone' => 'Most codes a day for one phone number',
        'identity_code_per_ip_per_hour' => 'Most codes an hour from one internet address',
        'identity_code_per_ip_range_per_day' => 'Most codes a day from one network',
        'identity_code_checks_per_ip_per_minute' => 'Most code checks a minute from one internet address',
        'identity_code_allowed_regions' => 'Countries that can get codes',
        'identity_code_whatsapp_enabled' => 'Send codes by WhatsApp',
        'help' => [
            'member_trusted_days' => 'Each code sign-in trusts the phone or computer for this long. Members can sign out any device in the app.',
            'code_per_ip_range_per_day' => 'Counts nearby addresses together (the same /24 or /48 network). This stops people running up your text message bill.',
            'code_allowed_regions' => 'Two-letter country codes, such as NG. Codes are only sent to mobile numbers from these countries.',
            'code_whatsapp_enabled' => 'Only works once WhatsApp is set up.',
        ],
    ],

    'phone' => [
        'title' => "What's your phone number?",
        'body' => "We'll text you a :length-digit code to check it's you.",
        'label' => 'Phone number',
        'hint' => 'Like 0803 412 7756',
        'button' => 'Send code',
        'empty' => 'Enter your phone number',
        'never_ask' => 'We will never ask for your bank PIN, card PIN or password.',
    ],

    'code' => [
        'title' => 'Enter the code',
        'sent_to' => 'Sent to :phone',
        'change' => 'Change number',
        'label' => ':length-digit code',
        'resend_in' => 'Send a new code in :time',
        'resend' => 'Send a new code',
        'by_whatsapp' => 'Send by WhatsApp instead',
        'never_call' => 'We will never call to ask for this code. Do not share it with anyone.',
        'button' => 'Continue',
        'empty' => 'Enter the code we sent you',
        'numbers_only' => 'The code is numbers only. Check the text message and try again.',
        'resent' => 'We sent you a new code.',
        'sent_whatsapp' => 'We sent the code to your WhatsApp.',
    ],

    'codes' => [
        'refused' => [
            'region_not_allowed' => 'Enter a Nigerian mobile number',
            'not_mobile' => 'Enter a mobile number. We cannot send a code to a landline.',
            'resend_too_soon' => '{1} Wait 1 second, then ask for a new code.|[2,*] Wait :count seconds, then ask for a new code.',
            'daily_cap_phone' => "You've asked for a lot of codes today. Try again tomorrow, or contact us.",
            'ip_limited' => "{1} You've tried too many times. Wait 1 minute, then try again.|[2,*] You've tried too many times. Wait :count minutes, then try again.",
            'range_limited' => "You've asked for a lot of codes today. Try again tomorrow, or contact us.",
            'sms_unavailable' => 'We cannot send codes right now. Try again in a few minutes. If it keeps happening, contact us.',
            'channel_unavailable' => 'We cannot send codes right now. Try again in a few minutes. If it keeps happening, contact us.',
        ],
        'failed' => [
            'no_code' => 'We do not have a code for this number. Send a new code.',
            'expired' => 'That code has expired. We can send you a new one.',
            'wrong' => 'That code is not right. Check the text message and try again.',
            'too_many_attempts' => "You've tried too many times. Send a new code.",
            'too_many_checks' => "{1} You've tried too many times. Wait 1 minute, then try again.|[2,*] You've tried too many times. Wait :count minutes, then try again.",
            'account_suspended' => 'Your account is paused. Contact us to find out why.',
            'account_closed' => 'You cannot sign in here with this number. Contact us if you think you should be able to.',
            'not_member_account' => 'You cannot sign in here with this number. Contact us if you think you should be able to.',
        ],
    ],

    'devices' => [
        'title' => 'Security and devices',
        'where' => "Where you're signed in",
        'this' => 'This device',
        'active_now' => ':device · Active now',
        'last_used' => 'Last used :date',
        'sign_out' => 'Sign out',
        'sign_out_named' => 'Sign out of :device',
        'sign_out_all' => 'Sign out everywhere',
        'unknown' => "See a device you don't know? Sign out everywhere, then contact us. We will never call to ask for your code.",
        'signed_out_one' => 'Signed out of :device.',
        'signed_out_others' => 'Signed out on all other devices.',
        'signed_out_here' => 'You were signed out on this device.',
        'kind' => [
            'android' => 'Android phone',
            'iphone' => 'iPhone',
            'ipad' => 'iPad',
            'windows' => 'Windows computer',
            'mac' => 'Mac',
            'linux' => 'Linux computer',
            'other' => 'Phone or computer',
        ],
        'current' => [
            'android' => 'This phone',
            'iphone' => 'This phone',
            'ipad' => 'This iPad',
            'windows' => 'This computer',
            'mac' => 'This computer',
            'linux' => 'This computer',
            'other' => 'This phone or computer',
        ],
    ],

    'sms' => [
        'code' => ':brand: your code is :value. It expires in :minutes minutes. We will never call to ask for this code.',
        'new_device' => ':brand: new sign-in on :device at :time. Not you? In the app go to Me, then Security and devices, and choose Sign out everywhere.',
    ],

    'permissions' => [
        'staff_view' => 'see staff accounts',
        'staff_manage' => 'invite, change and suspend staff',
        'roles_manage' => 'change roles and what they can do',
        'sessions_manage' => 'sign people out',
    ],

    'nav' => [
        'people' => 'People',
    ],

    'staff' => [
        'title' => 'Staff',
        'one' => 'staff member',
        'name' => 'Name',
        'email' => 'Email address',
        'status' => 'Status',
        'roles' => 'Roles',
        'statuses' => [
            'invited' => 'Invited',
            'active' => 'Active',
            'suspended' => 'Suspended',
            'deleted' => 'Deleted',
        ],
        'invite' => 'Invite someone',
        'invited' => 'We emailed an invitation to :email',
        'change_roles' => 'Change roles',
        'roles_saved' => 'Roles saved',
        'suspend' => 'Suspend',
        'suspend_effects' => 'They are signed out at once and cannot sign in until an owner lets them back in.',
        'suspended' => 'Account suspended',
    ],

    'roles' => [
        'title' => 'Roles',
        'one' => 'role',
        'create' => 'Add a role',
        'edit' => 'Change a role',
        'name' => 'Name',
        'can' => 'What they can do',
        'permissions' => 'What this role can do',
        'summary' => 'Can :list.',
        'summary_none' => 'Cannot do anything yet.',
        'and' => 'and',
        'owner_summary' => 'Can do everything.',
        'owner_locked' => 'The Owner role can always do everything, so you cannot change it.',
        'name_taken' => 'There is already a role with this name.',
        'unknown_permission' => 'Choose permissions from the list.',
    ],
];
