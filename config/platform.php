<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Subscription lifecycle
    |--------------------------------------------------------------------------
    |
    | Billing is provider-agnostic until a payment provider is approved. These
    | values only control the internal trial/grace/retention lifecycle.
    |
    */
    'default_plan_code' => env('PLATFORM_DEFAULT_PLAN', 'starter'),
    'past_due_grace_days' => (int) env('PLATFORM_PAST_DUE_GRACE_DAYS', 7),

    /*
    |--------------------------------------------------------------------------
    | Operations monitoring
    |--------------------------------------------------------------------------
    */
    'scheduler_stale_minutes' => (int) env('PLATFORM_SCHEDULER_STALE_MINUTES', 5),
    'queue_stale_minutes' => (int) env('PLATFORM_QUEUE_STALE_MINUTES', 10),

    'backup_retention_days' => (int) env('PLATFORM_BACKUP_RETENTION_DAYS', 14),
    'data_retention_days' => (int) env('PLATFORM_DATA_RETENTION_DAYS', 365),

    /*
    |--------------------------------------------------------------------------
    | Scheduled jobs shown on the platform operations page
    |--------------------------------------------------------------------------
    */
    'scheduled_commands' => [
        ['command' => 'memberku:heartbeat', 'schedule' => 'Setiap menit', 'purpose' => 'Heartbeat scheduler'],
        ['command' => 'memberku:expire-redemptions', 'schedule' => 'Setiap menit', 'purpose' => 'Kedaluwarsa token penukaran'],
        ['command' => 'memberku:expire-memberships', 'schedule' => 'Harian 00:05', 'purpose' => 'Kedaluwarsa membership'],
        ['command' => 'memberku:expire-stamps', 'schedule' => 'Harian 00:15', 'purpose' => 'Kedaluwarsa stamp per lot'],
        ['command' => 'memberku:process-subscriptions', 'schedule' => 'Harian 00:30', 'purpose' => 'Siklus trial, past due, dan suspended'],
    ],
];
