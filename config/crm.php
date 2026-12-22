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

    // The headings on the Settings page, by the first part of a setting's key.
    'setting_groups' => [
        'company' => 'General', 'support' => 'General', 'security' => 'General', 'hours' => 'Leads and working hours', 'leads' => 'Leads and working hours',
        'units' => 'Units', 'matching' => 'Matching', 'reports' => 'Report emails',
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

        // Matching: points out of 100, and how far off still earns part of them.
        'matching.weight_location' => [
            'label' => 'Points for: Location',
            'help' => 'The six points must add up to 100.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,100'],
            'default' => 30,
        ],
        'matching.weight_budget' => [
            'label' => 'Points for: Price and budget',
            'help' => 'Out of 100.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,100'],
            'default' => 25,
        ],
        'matching.weight_bhk' => [
            'label' => 'Points for: Bedrooms',
            'help' => 'Out of 100.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,100'],
            'default' => 20,
        ],
        'matching.weight_rate' => [
            'label' => 'Points for: Rate per sq ft',
            'help' => 'Out of 100.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,100'],
            'default' => 10,
        ],
        'matching.weight_area' => [
            'label' => 'Points for: Area',
            'help' => 'Out of 100.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,100'],
            'default' => 10,
        ],
        'matching.weight_possession' => [
            'label' => 'Points for: Possession',
            'help' => 'Out of 100.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,100'],
            'default' => 5,
        ],
        'matching.threshold' => [
            'label' => 'Keep matches from (points)',
            'help' => 'A customer is suggested for a project from this score. Changes to matching apply overnight.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:1,100'],
            'default' => 60,
        ],
        'matching.partial_percent' => [
            'label' => 'Points for a near fit (%)',
            'help' => 'Such as another place on the same corridor, or one bedroom more or less.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,100'],
            'default' => 50,
        ],
        'matching.budget_percent' => [
            'label' => 'Price may be over budget by (%)',
            'help' => 'Within this it is a near fit; above it, no fit.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,50'],
            'default' => 10,
        ],
        'matching.rate_percent' => [
            'label' => 'Rate may be above expected by (%)',
            'help' => 'Within this it is a near fit.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,50'],
            'default' => 5,
        ],
        'matching.area_percent' => [
            'label' => 'Area may differ by (%)',
            'help' => 'Within this it is a near fit.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,50'],
            'default' => 10,
        ],
        'matching.possession_months' => [
            'label' => 'Possession may be late by (months)',
            'help' => 'Within this it is a near fit.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,36'],
            'default' => 6,
        ],
        'matching.bought_elsewhere_months' => [
            'label' => 'Leave out customers who bought elsewhere for (months)',
            'help' => 'Counted from the day the lead was lost.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,60'],
            'default' => 12,
        ],
        'matching.booked_months' => [
            'label' => 'Leave out customers who booked with us for (months)',
            'help' => 'Unless they are also looking for something else.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:0,60'],
            'default' => 12,
        ],
        'matching.reply_days' => [
            'label' => 'Remind about a match after (days without a reply)',
            'help' => 'Counted from the day project details were sent.',
            'type' => 'integer',
            'rules' => ['required', 'integer', 'between:1,14'],
            'default' => 2,
        ],

        // Report emails.
        'reports.daily_to' => [
            'label' => 'Daily report goes to',
            'help' => 'Managers get their team, admins the whole company.',
            'type' => 'choice',
            'options' => ['everyone' => 'Everyone, each with their own numbers', 'managers' => 'Managers and admins', 'admins' => 'Admins only', 'nobody' => 'Nobody'],
            'rules' => ['required', 'in:everyone,managers,admins,nobody'],
            'default' => 'everyone',
        ],
        'reports.daily_time' => [
            'label' => 'Daily report is sent at',
            'help' => 'Monday to Saturday. Monday covers Saturday and Sunday. 24-hour clock, such as 08:30.',
            'type' => 'string',
            'rules' => ['required', 'date_format:H:i'],
            'message' => 'Enter a time such as 08:30',
            'default' => '08:30',
        ],
        'reports.weekly_to' => [
            'label' => 'Weekly report goes to',
            'help' => 'Managers get their team, admins the whole company.',
            'type' => 'choice',
            'options' => ['managers' => 'Managers and admins', 'admins' => 'Admins only', 'nobody' => 'Nobody'],
            'rules' => ['required', 'in:managers,admins,nobody'],
            'default' => 'managers',
        ],
        'reports.weekly_time' => [
            'label' => 'Weekly report is sent at',
            'help' => 'Every Monday. 24-hour clock, such as 09:00.',
            'type' => 'string',
            'rules' => ['required', 'date_format:H:i'],
            'message' => 'Enter a time such as 09:00',
            'default' => '09:00',
        ],
        'reports.monthly_to' => [
            'label' => 'Monthly report goes to',
            'help' => 'Managers get their team, admins the whole company.',
            'type' => 'choice',
            'options' => ['managers' => 'Managers and admins', 'admins' => 'Admins only', 'nobody' => 'Nobody'],
            'rules' => ['required', 'in:managers,admins,nobody'],
            'default' => 'managers',
        ],
        'reports.monthly_time' => [
            'label' => 'Monthly report is sent at',
            'help' => 'On the 1st. 24-hour clock, such as 09:00.',
            'type' => 'string',
            'rules' => ['required', 'date_format:H:i'],
            'message' => 'Enter a time such as 09:00',
            'default' => '09:00',
        ],
        'reports.extra_emails' => [
            'label' => 'Also send the weekly and monthly reports to',
            'help' => 'Email addresses separated by commas. They get the whole company\'s numbers, so only add people who may see them.',
            'type' => 'string',
            'rules' => ['nullable', 'string', 'max:500', 'regex:/^\s*[^\s,@]+@[^\s,@]+\.[^\s,@]+(\s*,\s*[^\s,@]+@[^\s,@]+\.[^\s,@]+)*\s*$/'],
            'message' => 'Write email addresses separated by commas',
            'default' => '',
        ],
    ],

];
