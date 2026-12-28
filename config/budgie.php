<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enable Budgie
    |--------------------------------------------------------------------------
    |
    | Master switch. When false, no budget is enforced anywhere. Code you measure
    | yourself with Budgie::measure() or assertWithin() is still counted.
    |
    */

    'enabled' => env('BUDGIE_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Throw on breach
    |--------------------------------------------------------------------------
    |
    | Throw a BudgetExceededException when a scope goes over budget. Null means
    | "throw while running tests, never anywhere else", which is what you want:
    | CI fails loudly, production only logs, stores and dispatches the event.
    |
    */

    'throw' => env('BUDGIE_THROW'),

    /*
    |--------------------------------------------------------------------------
    | Production sampling
    |--------------------------------------------------------------------------
    |
    | Outside of tests, only this fraction of scopes is metered (0.0 to 1.0).
    | Metering is cheap, but sampling keeps busy apps from logging every hit.
    | Tests always meter every scope.
    |
    */

    'sample_rate' => (float) env('BUDGIE_SAMPLE_RATE', 1.0),

    /*
    |--------------------------------------------------------------------------
    | Throttle
    |--------------------------------------------------------------------------
    |
    | Outside of tests, a target that keeps going over budget on the same
    | metrics is only reported once in this many seconds: one event, one log
    | entry, one stored breach. Uses your default cache store. 0 reports every
    | breach.
    |
    */

    'throttle' => (int) env('BUDGIE_THROTTLE', 60),

    /*
    |--------------------------------------------------------------------------
    | Trace
    |--------------------------------------------------------------------------
    |
    | Name the file and line behind a breach: the loop that repeats a query, or
    | the log entry, exception or request that broke the limit. The stack is
    | only read once per repeated query, not for every query.
    |
    */

    'trace' => env('BUDGIE_TRACE', true),

    /*
    |--------------------------------------------------------------------------
    | Baselines
    |--------------------------------------------------------------------------
    |
    | You don't have to pick numbers. A bare #[Budgie] (or any limit you leave
    | out) is held to its recorded baseline plus a tolerance. Record or refresh
    | the baseline by running your tests with recording on:
    |
    |   BUDGIE_RECORD=true vendor/bin/pest
    |
    | Set BUDGIE_RECORD on the command line like this, not in .env: while it is
    | on, tests record the baseline instead of enforcing it. It does nothing
    | outside of tests.
    |
    | Commit the file. Baselines guard queries, duplicates, http, logs,
    | exceptions and events; time is too noisy to baseline, so `ms` only
    | applies when you set it yourself.
    |
    | Tolerance: allowed = baseline + max(absolute, baseline * percent / 100).
    | Duplicates, HTTP calls and exceptions are held to the baseline exactly.
    |
    */

    'baseline' => [
        'enabled' => env('BUDGIE_BASELINE', true),
        'record' => env('BUDGIE_RECORD', false),
        'path' => base_path('budgie-baseline.json'),
        'tolerance' => [
            'queries' => ['absolute' => 2, 'percent' => 10],
            'duplicates' => ['absolute' => 0, 'percent' => 0],
            'http' => ['absolute' => 0, 'percent' => 0],
            'logs' => ['absolute' => 2, 'percent' => 10],
            'exceptions' => ['absolute' => 0, 'percent' => 0],
            'events' => ['absolute' => 5, 'percent' => 10],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | What to watch
    |--------------------------------------------------------------------------
    */

    'watch' => [
        // Where budgets apply
        'routes' => true,
        'livewire' => true,
        'jobs' => true,
        'commands' => true,

        // What gets counted
        'http' => true,         // outgoing requests made with the Http client
        'logs' => true,         // log entries written (MessageLogged)
        'exceptions' => true,   // exceptions reported by the exception handler
        'events' => true,       // cache, mail, notifications and queued jobs, for the `events` estimate
    ],

    /*
    |--------------------------------------------------------------------------
    | Default budgets
    |--------------------------------------------------------------------------
    |
    | Budgets applied to every scope of a kind, even without an attribute.
    | Attributes are layered on top: a limit an attribute leaves out is
    | inherited from here. Null means no default.
    |
    |   'routes' => true,                       // every route: no worse than its baseline
    |   'routes' => ['duplicates' => 0],        // every route: no N+1, plus its baseline
    |   'routes' => ['queries' => 50],          // a fixed ceiling
    |
    */

    'defaults' => [
        'routes' => null,
        'livewire' => null,
        'jobs' => null,
        'commands' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Exclusions
    |--------------------------------------------------------------------------
    |
    | Routes (by URI or name, wildcards allowed) and commands that default
    | budgets should never apply to. Attributes on your own code always apply.
    |
    */

    'except' => [
        'routes' => [
            '_debugbar/*', 'telescope*', 'horizon*', 'pulse*', 'livewire*', 'up', 'sanctum/csrf-cookie',
        ],
        'commands' => [
            'queue:work', 'queue:listen', 'horizon*', 'schedule:work', 'schedule:run', 'octane:*',
            'reverb:*', 'pulse:*', 'serve', 'tinker', 'package:discover', 'vendor:publish',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Query filtering
    |--------------------------------------------------------------------------
    |
    | Only count queries on these connections (null = all), and skip queries
    | matching these patterns (lowercased SQL, wildcards allowed).
    |
    | ignore_framework_queries skips what Laravel's own database cache, session
    | and queue drivers run. Tests usually use the array and sync drivers, so
    | counting them would put production over a baseline recorded in tests.
    |
    */

    'ignore_framework_queries' => true,

    'connections' => null,

    'ignore_queries' => [
        '*budgie_breaches*',
        '*telescope_entries*',
        '*pulse_entries*',
        '*pulse_aggregates*',
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    */

    'log' => [
        'enabled' => env('BUDGIE_LOG', true),
        'channel' => env('BUDGIE_LOG_CHANNEL'),
        'level' => 'warning',
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage (powers the Filament widgets)
    |--------------------------------------------------------------------------
    |
    | Record every breach in the database. Publish and run the migration first:
    |   php artisan vendor:publish --tag="budgie-migrations" && php artisan migrate
    | Old rows are removed by `php artisan model:prune` after prune_after_days
    | (null keeps them).
    |
    */

    'store' => [
        'enabled' => env('BUDGIE_STORE', false),
        'connection' => env('BUDGIE_DB_CONNECTION'),
        'table' => 'budgie_breaches',
        'prune_after_days' => 14,
    ],

    /*
    |--------------------------------------------------------------------------
    | Coverage report
    |--------------------------------------------------------------------------
    |
    | Directories `php artisan budgie:coverage` scans for Livewire components,
    | queued jobs and Artisan commands. Routes are read from the router.
    |
    */

    'coverage' => [
        'paths' => [
            'app',
        ],
    ],

];
