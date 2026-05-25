<?php
return [
    'rate_limit' => [
        'enabled' => true,
        'max_requests' => 60,      // requests per minute
        'decay_minutes' => 1,
    ],
    'environment' => APP_ENV ?: 'production',
    'timezone' => 'Asia/Kolkata',
];