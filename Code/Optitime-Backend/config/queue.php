<?php

return [
    // Work that must wait has workers of its own (App\Console\Kernel); the rest is done at once.
    'default' => env('QUEUE_CONNECTION', 'sync'),
];
