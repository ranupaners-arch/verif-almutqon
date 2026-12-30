<?php

return [
    'max_attempts' => (int) env('MAX_LOGIN_ATTEMPTS', 5),
    'window_seconds' => (int) env('LOGIN_RATE_WINDOW_SECONDS', 900),
];
