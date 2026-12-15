<?php

namespace App\Http;

use App\Http\Middleware\AllowSchedulingAccess;
use App\Http\Middleware\AnswerIfChanged;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\CheckMaintenanceMode;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureSecurityRequirements;
use App\Http\Middleware\EnsureStepUpVerified;
use App\Http\Middleware\RememberAnswer;
use App\Http\Middleware\RequestBudget;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrustProxies;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ValidateSignature;

class Kernel extends HttpKernel
{
    /** What every request goes through. */
    protected $middleware = [
        TrustProxies::class,
        HandleCors::class,
        PreventRequestsDuringMaintenance::class,
        ValidatePostSize::class,
        TrimStrings::class,
        ConvertEmptyStringsToNull::class,
    ];

    protected $middlewareGroups = [
        // The server has no pages: nothing here keeps a session or a cookie.
        'web' => [],

        'api' => [
            AssignRequestId::class,
            AnswerIfChanged::class,
            SetLocale::class,
            CheckMaintenanceMode::class,
            RequestBudget::class,
            SubstituteBindings::class,
        ],
    ];

    protected $middlewareAliases = [
        'auth' => Authenticate::class,
        'signed' => ValidateSignature::class,
        'throttle' => ThrottleRequests::class,
        'schedule.access' => AllowSchedulingAccess::class,
        'permission' => EnsurePermission::class,
        'account.active' => EnsureAccountActive::class,
        'security.requirements' => EnsureSecurityRequirements::class,
        'step_up' => EnsureStepUpVerified::class,
        // For systems outside this one, which have a key rather than an account.
        'api_key' => AuthenticateApiKey::class,
        // Finished answers given again until something they were read from changes.
        'remember' => RememberAnswer::class,
    ];
}
