<?php

declare(strict_types=1);

return [
    'module' => [
        'label' => 'Deals',
    ],
    'nav' => [
        'offers' => 'Deals',
    ],
    'terms' => [
        'offer_category' => [
            'medicine' => 'Medicine',
            'food' => 'Food',
            'transport' => 'Transport',
            'school' => 'School',
            'health' => 'Health',
            'phone_data' => 'Phone and data',
            'household' => 'Household',
            'clothing' => 'Clothing',
            'services' => 'Services',
            'union_services' => 'For unions',
            'other' => 'Other',
        ],
    ],
    // Partner portal wording (ui-copy §4 allows "offer" there).
    'type' => [
        'instore_rotating' => 'In-store code that changes',
        'qr_scan' => 'QR scan at the till',
        'instore_static' => 'Same code for everyone',
        'online_code' => 'Online code',
        'online_link' => 'Online link',
        'member_price' => 'Sold in the app',
        'referral' => 'Call back',
    ],
    'status' => [
        'draft' => 'Draft',
        'in_review' => 'In review',
        'changes_requested' => 'Changes needed',
        'scheduled' => 'Scheduled',
        'live' => 'Live',
        'paused' => 'Paused',
        'ended' => 'Ended',
        'rejected' => 'Not accepted',
    ],
    'saving' => [
        'percent' => ':value% off',
        'amount' => ':value off',
        'free' => 'Free :item',
    ],
    'permissions' => [
        'offers_view' => 'see deals',
        'offers_review' => 'review deals',
        'offers_manage' => 'change any deal',
        'reviews_moderate' => 'moderate shop reviews',
        'reports_manage' => 'handle deal reports',
        'featured_manage' => 'choose featured deals',
        'settings_manage' => 'change deal settings',
        'deals_manage' => 'add and change the business\'s deals',
        'codes_check' => 'check member codes at the till',
        'redemptions_view' => 'see deals used',
        'redemptions_reverse' => 'reverse a deal used by mistake',
        'reviews_reply' => 'reply to shop reviews',
        'enquiries_answer' => 'answer union enquiries',
        'union_rules_manage' => 'choose which deals members see',
        'services_view' => 'see deals for unions',
        'services_enquire' => 'send enquiries about deals for unions',
    ],
];
