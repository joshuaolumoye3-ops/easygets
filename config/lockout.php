<?php

return [
    // Wrong attempts allowed before an account is locked for a while.
    'max_attempts' => max(1, (int) env('LOGIN_MAX_ATTEMPTS', 5)),

    // Length of the 1st, 2nd, 3rd and later locks, in minutes. The last one repeats.
    'lock_minutes' => [30, 120, 300, 1440],
];
