<?php

/*
| Settings for the custom security layer in app/Security, app/Rules and app/Http/Middleware.
*/
return [

    // Role -> permissions. Anything that is not listed is denied.
    'roles' => [
        'member' => [],
        'moderator' => ['category.create', 'review.delete'],
        'admin' => ['category.create', 'review.delete', 'dashboard.view', 'users.manage', 'audit.view'],
    ],

    'login' => [
        // failed attempts on one account => seconds locked
        'account_steps' => [5 => 60, 8 => 300, 10 => 900],
        // failed attempts from one IP address (any account) => seconds locked
        'ip_steps' => [30 => 900],
        // the counter starts again after this many quiet seconds
        'forget_after' => 3600,
    ],

    'password' => ['min' => 10, 'max_bytes' => 72, 'history' => 5],

    'session' => [
        'idle_seconds' => (int) env('SECURITY_IDLE_SECONDS', 900),
        'absolute_seconds' => (int) env('SECURITY_ABSOLUTE_SECONDS', 28800),
    ],

    'action_token_seconds' => 900,

    'upload' => [
        'max_bytes' => 2 * 1024 * 1024,
        'max_side' => 4000,
        'root' => storage_path('app/uploads'),
    ],

    'cuisines' => ['Malaysian', 'Italian', 'Mexican', 'Chinese', 'French', 'Arabic', 'Indian', 'Japanese'],

    'common_passwords' => [
        'password', 'qwerty', '123456', 'letmein', 'welcome', 'iloveyou', 'admin', 'abc123', 'monkey', 'dragon',
        'football', 'sunshine', 'princess', 'p@ssw0rd', 'p@ssword', 'passw0rd', 'malaysia',
    ],
];
