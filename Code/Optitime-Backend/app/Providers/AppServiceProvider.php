<?php

namespace App\Providers;

use App\Http\JsonAnswers;
use App\Services\System\MaintenanceMode;
use App\Services\System\SettingsService;
use App\Support\Database\TableWatch;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One instance per request, so settings are read from the store once.
        $this->app->singleton(SettingsService::class);
        $this->app->singleton(MaintenanceMode::class);
        $this->app->singleton(TableWatch::class);
        $this->app->singleton(ResponseFactory::class, JsonAnswers::class);
    }

    public function boot(): void
    {
        // What is written to each table, for the answers kept until it changes.
        // (Who follows each model's own changes is said on the model: `ObservedBy`.)
        TableWatch::follow($this->app);
    }
}
