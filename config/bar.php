<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Bar Board Wait Time Thresholds (Minutes)
    |--------------------------------------------------------------------------
    | Waiting time counts from payment (paid_at). The badge turns warning at
    | `wait_warning_minutes` and late at `wait_late_minutes`.
    */
    'wait_warning_minutes' => (int) env('BAR_WAIT_WARNING_MINUTES', 10),
    'wait_late_minutes' => (int) env('BAR_WAIT_LATE_MINUTES', 15),
];
