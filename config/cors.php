<?php

// The phone app asks from an address of its own, and so does the website of an institute under its own domain. Both send no cookie: the app has a key in a
// header, the website needs none. Because of supports_credentials => false no other website can use what a browser is signed in to.
return [
    'paths' => ['api/*', 'brand/*', 'media/*', 'fonts/*'],
    'allowed_methods' => ['GET', 'POST'],
    'allowed_origins' => ['*'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Academy', 'X-Academy-App'],
    'exposed_headers' => [],
    'max_age' => 86400,
    'supports_credentials' => false,
];
