<?php

$origins = array_filter(array_map('trim', explode(',', env('FRONTEND_URL', 'http://localhost:4200'))));
// Local previews may be opened through either loopback hostname. Production uses only configured origins.
if (in_array(env('APP_ENV'), ['local', 'preview', 'testing'], true)) {
    $origins = array_values(array_unique([...$origins, 'http://localhost:4200', 'http://127.0.0.1:4200']));
}

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => $origins,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
