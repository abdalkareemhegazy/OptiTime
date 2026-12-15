<?php

return [
    'disks' => [
        // What is uploaded and exported is given out by the API alone, under each file's own permission.
        'local' => ['driver' => 'local', 'root' => storage_path('app'), 'serve' => false, 'throw' => false],
    ],
];
