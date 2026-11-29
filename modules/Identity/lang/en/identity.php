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
