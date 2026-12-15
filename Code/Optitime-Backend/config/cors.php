<?php

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    // Readable by the interface on another origin: the file name of a download,
    // the language an answer was written in, and when to try again.
    'exposed_headers' => ['Content-Disposition', 'Content-Language', 'Retry-After', 'ETag'],

    // How long a browser may keep the answer to its question (the OPTIONS request
    // it sends first when the interface is on another address). At 0 it asked
    // again before every single request, doubling them all.
    'max_age' => 7200,

    'supports_credentials' => false,

];
