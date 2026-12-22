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

    // Used for a project that has no payment plan of its own. "days" counts from the booking;
    // null waits for a stage of construction, and the date is filled in on the booking.
    'payment_plan' => [
        ['title' => 'On booking', 'percent' => 10, 'days' => 0],
        ['title' => 'On agreement', 'percent' => 10, 'days' => 30],
        ['title' => 'Foundation complete', 'percent' => 20, 'days' => null],
        ['title' => 'Structure complete', 'percent' => 25, 'days' => null],
        ['title' => 'Finishing work', 'percent' => 25, 'days' => null],
        ['title' => 'On handover', 'percent' => 10, 'days' => null],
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
        'hours.start' => [
            'label' => 'Working day starts (hour)',
            'help' => 'First-response alerts and automatic retries run between these hours, all 7 days. 9 means 9 am.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,22', 'lt:values.hours_end'],
            'default' => 9,
        ],
        'hours.end' => [
            'label' => 'Working day ends (hour)',
            'help' => '24-hour clock: 20 means 8 pm.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:1,23'],
            'default' => 20,
        ],
        'leads.first_response_minutes' => [
            'label' => 'Call new leads within (minutes)',
            'help' => 'The executive is alerted when this passes without a call or message.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:5,240'],
            'default' => 15,
        ],
        'leads.escalate_minutes' => [
            'label' => 'Alert the manager after (minutes)',
            'help' => 'When a new lead is still not contacted.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:10,600', 'gte:values.leads_first_response_minutes'],
            'default' => 60,
        ],
        // One gap per retry, so this one setting holds both the gaps and the number of retries.
        'leads.retry_gaps' => [
            'label' => 'Retry unanswered calls after',
            'help' => 'One entry per retry, h for hours and d for days. "2h, 1d, 3d" means 3 retries; the next missed call goes to the manager. Up to 6.',
            'type' => 'string',
            'rules' => ['required', 'string', 'regex:/^\s*[1-9]\d?\s*[hd](\s*,\s*[1-9]\d?\s*[hd]){0,5}\s*$/i'],
            'message' => 'Write 1 to 6 gaps separated by commas, such as 2h, 1d, 3d',
            'default' => '2h, 1d, 3d',
        ],
        'leads.stale_days' => [
            'label' => 'Mark a lead stale after (days without activity)',
            'help' => 'Future prospects are not stale until their revisit date passes.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:1,90'],
            'default' => 7,
        ],
        'units.manager_block_days' => [
            'label' => 'Managers can block a unit for up to (days)',
            'help' => 'Between 2 and 60, counted from the day they set it. Executives always block for 48 hours.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:2,60'],
            'default' => 7,
        ],
    ],

];
