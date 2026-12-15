<?php

use Illuminate\Support\Str;

return [
    'default' => env('CACHE_DRIVER', 'file'),

    'prefix' => env('CACHE_PREFIX', Str::slug(env('APP_NAME', 'laravel'), '_').'_cache_'),

    // Nothing kept here is an object, only arrays and plain values: a leaked APP_KEY
    // cannot be turned into an attack through what the cache gives back.
    'serializable_classes' => false,
];
