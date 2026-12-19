<?php

/*
| Default reliability settings for every outside API (ITQAN API Integration
| Standard v2.0). A project overrides them, and adds its own APIs under
| 'integrations', in its own config/integrations.php.
*/

return [
    'defaults' => [
        'connect_timeout' => 5,
        'timeout' => 30,
        // Waits before retry 1, 2 and 3. The number of entries is the number of retries.
        'retry_delays' => [5, 15, 45],
        // Each wait is changed by up to ±25% so many jobs do not retry at the same moment.
        'jitter' => 0.25,
        // The whole operation, including all retries and waits, must end within this many seconds.
        'deadline' => 150,
        // A provider asking to wait longer than this is not waited for inside the job;
        // the work is kept and tried again later instead.
        'max_retry_after' => 60,
        // Circuit breaker: after this many failed calls in a row, calls stop for the cool-down.
        'circuit_failures' => 5,
        'circuit_cooldown' => 600,
        // The same alert is emailed at most once in this many minutes.
        'alert_every_minutes' => 60,
        // Call log rows older than this are deleted by api:prune-logs (run daily).
        'log_days' => 90,
    ],

    'integrations' => [],
];
