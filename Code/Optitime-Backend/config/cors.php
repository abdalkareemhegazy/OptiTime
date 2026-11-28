<?php

return [

    












    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    // Readable by the interface on another origin: the file name of a download,
    // the language an answer was written in, and when to try again.
    'exposed_headers' => ['Content-Disposition', 'Content-Language', 'Retry-After', 'ETag'],

    'max_age' => 0,

    'supports_credentials' => false,

];
