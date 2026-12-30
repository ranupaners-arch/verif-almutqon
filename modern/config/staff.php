<?php

return [
    'max_attempts' => (int) env('MAX_LOGIN_ATTEMPTS', 5),
    'window_seconds' => (int) env('LOGIN_RATE_WINDOW_SECONDS', 900),
    'recovery_enabled' => filter_var(env('STAFF_RECOVERY_ENABLED', false), FILTER_VALIDATE_BOOL),
    'max_reset_attempts' => max(1, (int) env('MAX_RESET_ATTEMPTS', 5)),
    'reset_window_seconds' => max(1, (int) env('RESET_RATE_WINDOW_SECONDS', 900)),
];
