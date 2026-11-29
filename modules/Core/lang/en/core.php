<?php

declare(strict_types=1);

return [
    'module' => [
        'label' => 'Core',
    ],

    'errors' => [
        'too_many_tries' => "{1} You've tried too many times. Wait 1 minute, then try again.|[2,*] You've tried too many times. Wait :count minutes, then try again.",
    ],

    'settings' => [
        'core_installed_at' => 'Date set up',
        'core_locales' => 'Languages people can choose',
        'core_default_locale' => 'Default language',
        'core_hosts_admin' => 'Admin panel web address',
        'core_announcement_enabled' => 'Show the announcement',
        'core_announcement_text' => 'Announcement text',
        'core_announcement_level' => 'Announcement type',
        'core_maintenance_secret' => 'Maintenance bypass secret',
        'core_security_csp_report_only' => 'Report content policy problems without blocking',
        'core_security_admin_ip_allowlist' => 'IP addresses allowed into the admin panel',
        'core_errors_digest_enabled' => 'Send a daily error summary',
        'brand_name' => 'Name',
        'brand_short_name' => 'Short name',
        'brand_code' => 'Code for member IDs',
        'brand_tagline' => 'Tagline',
        'brand_legal_name' => 'Legal name',
        'brand_address' => 'Address',
        'brand_support_email' => 'Help email address',
        'brand_support_phone' => 'Help phone number',
        'brand_whatsapp_number' => 'WhatsApp number',
        'brand_social' => 'Social media links',
        'brand_logo' => 'Logo',
        'brand_logo_dark' => 'Logo for dark backgrounds',
    ],
];
