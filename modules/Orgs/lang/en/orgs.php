<?php

declare(strict_types=1);

return [
    'module' => [
        'label' => 'Unions and branches',
    ],

    'nav' => [
        'unions' => 'Unions',
    ],

    'types' => [
        'federation' => 'Federation',
        'union' => 'Union',
        'council' => 'State council',
        'branch' => 'Branch',
    ],

    'statuses' => [
        'onboarding' => 'Setting up',
        'active' => 'Active',
        'suspended' => 'Paused',
    ],

    'permissions' => [
        'organisations_view' => 'see unions and branches',
        'organisations_manage' => 'add, change and pause unions and branches',
    ],

    'errors' => [
        'name_taken' => 'There is already an organisation called :name here.',
        'slug_taken' => 'This web name is already used. Choose another.',
        'parent' => 'A :type cannot go under this organisation. Choose another one.',
        'parent_required' => 'Choose what this belongs to.',
    ],

    'resource' => [
        'one' => 'organisation',
        'title' => 'Organisations',
        'create' => 'Add an organisation',
        'name' => 'Name',
        'short_name' => 'Short name',
        'short_name_hint' => 'Such as NUT or MHWUN.',
        'slug' => 'Web name',
        'slug_hint' => 'Used in web addresses. Leave empty to make one from the name.',
        'type' => 'Type',
        'parent' => 'Belongs to',
        'parent_none' => 'Nothing above it',
        'parent_choose' => 'Choose one',
        'parent_hint' => 'Choose the type first. Only organisations that can hold it are listed.',
        'state' => 'State',
        'lga' => 'Local government area',
        'status' => 'Status',
        'settings' => 'Settings',
        'suspend' => 'Pause',
        'suspend_heading' => 'Pause :name?',
        'suspend_effect' => 'Union admins and members of :name and every branch under it lose access to the union portal.',
        'reactivate' => 'Make active again',
        'reactivate_heading' => 'Make :name active again?',
        'reactivate_effect' => 'Union admins and members of :name get access again, unless an organisation above it is paused.',
        'reason' => 'Reason',
        'reason_hint' => 'Kept in the audit log.',
        'suspended' => ':name is paused.',
        'reactivated' => ':name is active again.',
    ],

    'settings' => [
        'title' => 'Settings for :name',
        'none' => 'No settings can be set for a :type yet.',
    ],

    'states' => [
        'AB' => 'Abia',
        'AD' => 'Adamawa',
        'AK' => 'Akwa Ibom',
        'AN' => 'Anambra',
        'BA' => 'Bauchi',
        'BY' => 'Bayelsa',
        'BE' => 'Benue',
        'BO' => 'Borno',
        'CR' => 'Cross River',
        'DE' => 'Delta',
        'EB' => 'Ebonyi',
        'ED' => 'Edo',
        'EK' => 'Ekiti',
        'EN' => 'Enugu',
        'FC' => 'Federal Capital Territory',
        'GO' => 'Gombe',
        'IM' => 'Imo',
        'JI' => 'Jigawa',
        'KD' => 'Kaduna',
        'KN' => 'Kano',
        'KT' => 'Katsina',
        'KE' => 'Kebbi',
        'KO' => 'Kogi',
        'KW' => 'Kwara',
        'LA' => 'Lagos',
        'NA' => 'Nasarawa',
        'NI' => 'Niger',
        'OG' => 'Ogun',
        'ON' => 'Ondo',
        'OS' => 'Osun',
        'OY' => 'Oyo',
        'PL' => 'Plateau',
        'RI' => 'Rivers',
        'SO' => 'Sokoto',
        'TA' => 'Taraba',
        'YO' => 'Yobe',
        'ZA' => 'Zamfara',
    ],
];
