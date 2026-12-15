<?php

return [
    // The installation's language before anyone changes it on the settings
    // screen. Read here, not from app.locale, which each request overwrites
    // with the language it asked for.
    'default_locale' => env('APP_LOCALE', 'ar'),

    // The country the institution is in (ISO 3166-1 alpha-2), until someone
    // sets it on the settings screen: a student of another nationality is
    // offered as international, and new records start from it.
    'institution_country' => strtoupper((string) env('OPTITIME_INSTITUTION_COUNTRY', 'SY')),

    // Answers that take work are kept and given again until the data they were
    // read from changes (App\Http\Middleware\RememberAnswer). Off while testing,
    // where one transaction wraps each test and nothing is ever committed.
    'remember_answers' => (bool) env('OPTITIME_REMEMBER_ANSWERS', true),

    // Sign-in and account protection (plan: system_settings group "security").
    'security' => [
        // Wrong passwords in a row before the account is locked for a while.
        'max_login_attempts' => (int) env('OPTITIME_MAX_LOGIN_ATTEMPTS', 5),
        'lockout_minutes' => (int) env('OPTITIME_LOCKOUT_MINUTES', 15),
        // A device session ends after this many days without being used.
        'session_idle_days' => (int) env('OPTITIME_SESSION_IDLE_DAYS', 14),
        // Previous passwords that cannot be chosen again.
        'password_history' => 5,
        'password_min_length' => 8,
        // How long a confirmed step-up lets sensitive actions through.
        'step_up_minutes' => 10,
        // How long the second step of a two-factor sign-in stays open.
        'two_factor_challenge_minutes' => 5,
        'recovery_codes' => 8,
    ],

    'default_schedule_settings_path' => database_path('data/default_schedule_settings.json'),

    'backtracking' => [
        'max_backtracks' => 100_000,
        'max_seconds' => 300.0,
        'max_recursive_steps' => 500_000,
        'failed_state_cache_max' => 20_000,
        'failed_state_cache_min_depth' => 6,
        'dynamic_mcv_sample_size' => 28,
        'forward_check_sample_size' => 14,
        'hardest_unscheduled_limit' => 8,
        'progress_probe_interval' => 256,
    ],

    'notifications' => [
        // Model observers stay silent in console runs (seeders, artisan) unless enabled.
        'observers_in_console' => (bool) env('OPTITIME_NOTIFY_IN_CONSOLE', false),
    ],

    'generation' => [
        // A job still 'running' after this long is treated as crashed and failed.
        'stale_after_minutes' => (int) env('OPTITIME_GENERATION_STALE_MINUTES', 20),
        // How long one cron run keeps checking for newly queued jobs (under a minute).
        'worker_seconds' => (int) env('OPTITIME_GENERATION_WORKER_SECONDS', 50),
        'memory_limit' => env('OPTITIME_GENERATION_MEMORY_LIMIT', '512M'),
    ],

    // What `php artisan db:seed` tells of the current term on a development
    // machine: its timetable made, published and laid on its dates, then the
    // leave, lecture changes, bookings, requests and repairs so far. It runs
    // two whole-term generations (minutes), so the tests that seed everything
    // leave it out and test it on its own.
    'seed' => [
        'term_life' => (bool) env('OPTITIME_SEED_TERM_LIFE', true),
        // Of every hundred subjects, how many have their midterm sheet in by
        // the story's day (each student's mark saved and told, ~30 ms apiece).
        'midterm_sheets' => (int) env('OPTITIME_SEED_MIDTERM_SHEETS', 25),
    ],

    // Build, mend, polish (App\Scheduling\HybridScheduler). A ceiling: it stops
    // polishing once the week stops getting better.
    'hybrid' => [
        'max_seconds' => (float) env('OPTITIME_HYBRID_MAX_SECONDS', 60),
    ],

    'genetic' => [
        'population_size' => 80,
        'max_generations' => 200,
        // Ten seconds was not enough to finish building the first population
        // for a whole institution, let alone evolve it: the search loop ran
        // zero generations and handed back a repaired random individual. The
        // budget is a ceiling, not a target — a single faculty still converges
        // and stops in about three seconds — so raising it costs the small
        // problems nothing and lets the large one actually be solved.
        'max_seconds' => (float) env('OPTITIME_GENETIC_MAX_SECONDS', 45),
        'crossover_rate' => 0.8,
        'mutation_rate' => 0.03,
        'elitism' => 2,
    ],

    // The AI service (phase PAI): a Python service beside this API that only
    // this API calls, with signed requests. Its secret is OPTITIME_AI_SECRET,
    // else the file below, written the first time it is needed, which the
    // service reads too, so neither side's .env has to change.
    'ai' => [
        'url' => rtrim((string) env('OPTITIME_AI_URL', 'http://127.0.0.1:8001'), '/'),
        'secret' => env('OPTITIME_AI_SECRET'),
        'secret_file' => storage_path('app/private/ai.secret'),
        // Seconds to reach the service before calling it down: beside this API it is
        // reached at once, and a page that shows whether it runs waits this long.
        'connect_timeout' => (float) env('OPTITIME_AI_CONNECT_TIMEOUT', 0.5),
    ],
];
