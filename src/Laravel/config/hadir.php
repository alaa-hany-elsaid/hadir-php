<?php

return [
    'key' => env('HADIR_KEY'),
    'secret' => env('HADIR_SECRET'),
    // The secret that signs callbacks and events you receive (store page or webhook subscription).
    'webhook_secret' => env('HADIR_WEBHOOK_SECRET'),
    'base_url' => env('HADIR_BASE_URL', 'https://app.hadir.chat'),
    'max_retries' => (int) env('HADIR_MAX_RETRIES', 3),
];
