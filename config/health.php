<?php

return [

    /*
    | Thresholds of the ops:health checks.
    */

    'scheduler_max_age_minutes' => (int) env('HEALTH_SCHEDULER_MAX_AGE_MINUTES', 3),
    'queue_max_wait_minutes' => (int) env('HEALTH_QUEUE_MAX_WAIT_MINUTES', 5),
    'failed_jobs_window_minutes' => (int) env('HEALTH_FAILED_JOBS_WINDOW_MINUTES', 60),
    'agent_send_window_minutes' => (int) env('HEALTH_AGENT_SEND_WINDOW_MINUTES', 60),

    /*
    | Bearer token required by the health route. Unset (empty) makes the route 404.
    */

    'token' => env('PULSE_HEALTH_TOKEN'),

];
