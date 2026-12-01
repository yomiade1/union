<?php

declare(strict_types=1);

return [
    'module' => [
        'label' => 'Partners',
    ],
    'nav' => [
        'partners' => 'Partners',
    ],
    'permissions' => [
        'partners_view' => 'see partners',
        'partners_manage' => 'add and change partners',
        'applications_review' => 'review partner applications',
        'requirements_manage' => 'change partner requirements',
        'requirements_waive' => 'waive a partner requirement',
        'checks_view' => 'see partner identity checks',
        'agreements_manage' => 'write partner agreements',
        'settings_manage' => 'change partner settings',
        'portal_access' => 'use the partner portal',
        'business_manage' => 'change the business details',
        'brands_manage' => 'add and change brands',
        'locations_manage' => 'add and change locations',
        'agreements_sign' => 'sign the partner agreement',
        'bank_manage' => 'change the bank account',
        'team_manage' => 'add and remove team members',
    ],
    'settings' => [
        'partners_portal_mfa_required' => 'Partner portal users must set up an authenticator app',
    ],
    'portal' => [
        'tenant_label' => 'Business',
    ],
    'home' => [
        'title' => 'Home',
        'empty' => 'Your setup checklist will show here.',
    ],
    'errors' => [
        'other_account_type' => 'This email is already used by another kind of account.',
    ],
    'status' => [
        'draft' => 'Setting up',
        'submitted' => 'Sent for review',
        'in_review' => 'In review',
        'changes_requested' => 'Changes needed',
        'approved' => 'Approved',
        'live' => 'Live',
        'paused' => 'Paused',
        'suspended' => 'Suspended',
        'offboarded' => 'Left',
    ],
    'tier' => [
        'standard' => 'Standard',
        'trusted' => 'Trusted',
        'strategic' => 'Strategic',
    ],
    'flags' => [
        'duplicate_phone' => 'Phone number used by another partner',
        'duplicate_name' => 'Name close to another partner',
        'duplicate_cac' => 'CAC number used by another partner',
        'restricted_words' => 'Words that need a check',
        'name_mismatch' => 'Names do not match',
        'cac_corrected' => 'CAC details corrected by the partner',
        'new_business' => 'Registered less than a year ago',
    ],
    'location_status' => [
        'active' => 'Open',
        'closed' => 'Closed',
    ],
    'cac_type' => [
        'rc' => 'Company (RC)',
        'bn' => 'Business name (BN)',
        'it' => 'Incorporated trustees (IT)',
    ],
    'terms' => [
        'partner_type' => [
            'local_business' => 'Local business',
            'chain' => 'Chain',
            'national_brand' => 'National brand',
            'online_only' => 'Online only',
            'regulated' => 'Regulated business',
            'group_buy_supplier' => 'Group buy supplier',
        ],
        'partner_category' => [
            'pharmacy' => 'Pharmacy',
            'groceries' => 'Groceries and food',
            'restaurants' => 'Restaurants',
            'transport' => 'Transport',
            'telecoms' => 'Phone and data',
            'health_insurance' => 'Health insurance (HMO)',
            'insurance' => 'Insurance',
            'education' => 'Schools and education',
            'clothing' => 'Clothing',
            'electronics' => 'Electronics',
            'banking' => 'Banking',
            'lending' => 'Lending',
            'betting' => 'Betting',
            'alcohol' => 'Alcohol',
            'other' => 'Other',
        ],
    ],
];
