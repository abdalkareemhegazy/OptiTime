<?php

use Illuminate\Support\Facades\Route;

// The server has no pages of its own: whoever opens its address is sent to the interface, or told what this is.
Route::get('/', fn () => config('app.frontend_url')
    ? redirect()->away(config('app.frontend_url'))
    : response()->json(['name' => config('app.name'), 'api' => url('/api')]));
