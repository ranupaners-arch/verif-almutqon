<?php

return [
    'driver' => env('SESSION_DRIVER', 'file'),
    'cookie' => 'verif_pilot_session',
    'lifetime' => 60,
    'http_only' => true,
    'same_site' => 'lax',
];
