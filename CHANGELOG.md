# Changelog

All notable changes to `budgie` will be documented in this file.

## v1.0.1 - 28-12-2026

- Fixed: a breach on the first load of a Livewire component or Filament page was recorded with the URL of the page before it, for example the login page
- Fixed: `BUDGIE_RECORD=true` left in `.env` switched baselines off outside of tests and overwrote the baseline file with whatever the app was doing. Recording now only happens in tests
- Fixed: a typo in a PHPDoc type that failed static analysis

## v1.0.0 - 28-12-2026

First release.

### Budgets without magic numbers

- `#[Budgie(duplicates: 0)]` catches N+1 queries with no query count to choose
- Baselines: a bare `#[Budgie]` (or any limit left out) is held to its recorded baseline plus a tolerance. Record with `BUDGIE_RECORD=true vendor/bin/pest`, then commit `budgie-baseline.json`
- `Budgie::assertScales()` runs code against growing data and fails when the query count grows with it

### Failures you can act on

- Failures name the query and the file and line behind it: where a query repeats, or the log entry, exception or request that broke the limit
- Compiled Blade views and Livewire 4 single-file components are traced back to your own files
- The same location is stored with each breach and shown in the Filament table

### Where budgets apply

- `#[Budgie]` attribute for controllers, Livewire components and actions, Filament pages and widgets, queued jobs and Artisan commands
- `Route::...->budgie()` macro, and per-kind config defaults (`true` for baseline only)
- Filament plugin with panel-wide `pageBudget()` and `widgetBudget()`
- Optional fixed limits: `queries`, `duplicates`, `ms`, `http`, `logs`, `exceptions` and `events`

### Monitoring quota

- `logs`: log entries written per scope
- `exceptions`: exceptions actually reported (after `dontReport` and throttling) per scope
- `events`: an estimate of the monitoring events a scope produces (queries, HTTP, logs, exceptions, cache, mail, notifications, queued jobs), with a breakdown in the failure message

### Enforcement and reporting

- Throws in tests; samples, logs, dispatches `BudgetExceeded` and optionally records breaches in production
- `Budgie::measure()`, `Budgie::assertWithin()` and `Budgie::withoutBudgets()`
- `budgie:coverage` command showing limits, baselines and sources, with `--min`, `--strict`, `--uncovered` and `--json`
- Filament stats and breaches widgets, limited with `BudgiePlugin::authorize()` and showing the current environment
- A repeated breach is reported once per throttle window (`budgie.throttle`)
- URLs are recorded without query strings or tokens
- Laravel's own database cache, session and queue queries are not counted
- A broken listener, log channel or database never breaks the request being measured
