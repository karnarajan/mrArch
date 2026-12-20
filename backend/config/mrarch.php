<?php

return [
    'trial_days' => 14,
    'trial_user_limit' => 10,
    // Days of full access after a paid period ends, then days of read-only after a trial ends.
    'grace_days' => 7,
    'read_only_days' => 7,

    // Comma-separated emails that get the Super Admin console.
    'superadmin_emails' => array_values(array_filter(array_map(
        fn ($e) => strtolower(trim($e)),
        explode(',', (string) env('SUPERADMIN_EMAILS', ''))
    ))),

    // Key the deploy workflow sends to run migrations (no SSH on shared hosting).
    'deploy_key' => env('DEPLOY_KEY'),

    // Prices are placeholders until pricing is decided.
    'plans' => [
        'starter' => ['name' => 'Starter', 'users' => 5, 'projects' => 3, 'price' => ['INR' => 1499, 'USD' => 29]],
        'growth' => ['name' => 'Growth', 'users' => 15, 'projects' => null, 'price' => ['INR' => 3999, 'USD' => 79]],
        'pro' => ['name' => 'Pro', 'users' => 50, 'projects' => null, 'price' => ['INR' => 9999, 'USD' => 199]],
    ],
    'annual_months_charged' => 10, // pay 10 months, get 12

    'roles' => [
        'owner' => 'Owner',
        'admin' => 'Admin',
        'project_manager' => 'Project manager',
        'site_engineer' => 'Site engineer',
        'accountant' => 'Accountant',
        'storekeeper' => 'Storekeeper',
        'viewer' => 'Viewer',
    ],

    'permissions' => [
        'manage_billing' => ['owner'],
        'manage_team' => ['owner', 'admin'],
        'manage_projects' => ['owner', 'admin', 'project_manager'],
        'write_dpr' => ['owner', 'admin', 'project_manager', 'site_engineer'],
        'approve_dpr' => ['owner', 'admin', 'project_manager'],
        'manage_boq' => ['owner', 'admin', 'project_manager', 'accountant'],
        'view_rates' => ['owner', 'admin', 'project_manager', 'accountant'],
        'manage_modules' => ['owner', 'admin'],
    ],
];
