<?php

/*
| Fixed definitions for the CRM. Values an admin can change live in the
| settings table; the entries below describe them (type, rules, default).
*/

return [

    'first_admin' => [
        'name' => env('ADMIN_NAME', 'Admin'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'settings' => [
        'company.name' => [
            'label' => 'Company name',
            'help' => 'Shown on the sign-in page and in emails.',
            'type' => 'string',
            'rules' => ['required', 'string', 'max:100'],
            'default' => 'Honour Housing',
        ],
        'support.contact' => [
            'label' => 'Who to contact for help',
            'help' => 'Shown on error and "no access" pages, for example "Ramesh, 98400 12345".',
            'type' => 'string',
            'rules' => ['nullable', 'string', 'max:150'],
            'default' => '',
        ],
        'security.idle_minutes' => [
            'label' => 'Sign out after (minutes without activity)',
            'help' => 'Between 5 and 120 minutes. Background refreshes do not count as activity.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:5,120'],
            'default' => 30,
        ],
    ],

];
