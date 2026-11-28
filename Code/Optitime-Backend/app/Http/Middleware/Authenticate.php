<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    protected function redirectTo(Request $request): ?string
    {
        // API-only backend: there is no login page to redirect to, so unauthenticated
        // requests always get a JSON 401 instead of a 500 from a missing route.
        return null;
    }
}
