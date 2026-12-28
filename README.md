<p align="center">
  <a href="https://github.com/usamamuneerchaudhary/budgie">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/usamamuneerchaudhary/budgie/main/art/banner/readme-banner-dark.png">
      <img alt="Budgie. Stop your Laravel app getting slower or noisier." src="https://raw.githubusercontent.com/usamamuneerchaudhary/budgie/main/art/banner/readme-banner-light.png" width="100%">
    </picture>
  </a>
</p>

# Budgie

[![Latest Version on Packagist](https://img.shields.io/packagist/v/usamamuneerchaudhary/budgie?style=flat-square)](https://packagist.org/packages/usamamuneerchaudhary/budgie)
[![Total Downloads](https://img.shields.io/packagist/dt/usamamuneerchaudhary/budgie?style=flat-square)](https://packagist.org/packages/usamamuneerchaudhary/budgie)
[![CI](https://img.shields.io/github/actions/workflow/status/usamamuneerchaudhary/budgie/slipway.yml?branch=main&style=flat-square&label=CI)](https://github.com/usamamuneerchaudhary/budgie/actions/workflows/slipway.yml)
[![Licence](https://img.shields.io/packagist/l/usamamuneerchaudhary/budgie?style=flat-square)](https://github.com/usamamuneerchaudhary/budgie/blob/HEAD/LICENSE.md)

**Stop your Laravel app getting slower or noisier. Budgets for queries, logs, exceptions and API calls, checked in your tests and in production.**

Put `#[Budgie]` on a controller, Livewire component, Filament page, job or command. Budgie records what it spends today and fails your tests when a change makes it spend more. In production the same budgets log the problem, record it and show it in your Filament panel. You never have to guess how many queries a page "should" run.

- **Slower:** more queries than before, a query repeated in a loop (N+1), or a page over its time limit.
- **Noisier:** more logs, exceptions, API calls or monitoring events than before, so one code path can't use up your Nightwatch or Sentry quota.
- **Easy to fix:** failures name the query and the line in your app that caused it, in Blade templates too.

```php
use Usamamuneerchaudhary\Budgie\Attributes\Budgie;

class OrderController
{
    #[Budgie]
    public function index()
    {
        return view('orders.index', ['orders' => Order::latest()->paginate()]);
    }
}
```

Somebody adds `$order->customer->name` to the view and forgets to eager load it. The next test that touches the page fails:

```
Budgie: Route [GET /orders (OrderController@index)] went over budget
  - queries: 23 / 10 (+13), baseline 8 + 2 tolerance
  - duplicates: 14 / 0 (+14), baseline 0
      select * from "customers" where "customers"."id" = ? limit ? ran 15 times (likely N+1)
      at resources/views/orders/index.blade.php:12
  Worse than the recorded baseline. If that is intended, re-record it: BUDGIE_RECORD=true vendor/bin/pest
```

You don't need a dedicated test or assertion for this. Any test that already hits the route enforces its budget.

## No magic numbers

Nobody knows up front whether a page should run 12 queries or 20, and a hardcoded number tends to go one of two ways. Set it too tight and it breaks every time someone adds a legitimate query, so people just bump the number. Set it too loose and it never catches anything. Budgie gives you three tools that don't need a number:

| Tool | What it catches | Numbers you pick |
|---|---|---|
| `#[Budgie(duplicates: 0)]` | N+1s: the same query running again and again | none |
| `#[Budgie]` + a recorded **baseline** | Regressions: "this got worse than it was" | none, because Budgie measures them |
| `Budgie::assertScales()` | Queries that grow with the amount of data | none, because flat is the target |

You can still set fixed limits (`queries: 20`, `ms: 200`, `http: 1`) where you really do know the ceiling. They are optional.

## How it compares

Laravel has good tools for finding slow code. Budgie is for keeping it from coming back, across the whole app and not only for queries.

| Tool | Use it for | What Budgie does differently |
|---|---|---|
| `Model::preventLazyLoading()` | Blocking lazy loading in development. Built in, and worth turning on. | Also catches repeated queries that aren't lazy loads, and growth in any metric |
| [Laravel Query Detector](https://github.com/beyondcode/laravel-query-detector) | N+1 alerts while you browse in development | Fails your tests, and covers more than N+1 |
| [PHPUnit Query Count Assertions](https://github.com/mattiasgeniar/phpunit-query-count-assertions) | Assertions inside a test, including `EXPLAIN` checks for missing indexes, which Budgie doesn't have | Budgets sit on the code, so every test that touches it checks them |
| [QueryGuard](https://github.com/laramint/queryguard) | A query baseline for each test | A baseline for each route, component, job and command, also checked in production |
| Pulse, Telescope, Nightwatch | Seeing what production is doing | Stops the change before it ships. They work well together |

If you only want to spot N+1 queries while developing, Laravel Query Detector is a simpler choice.

## Requirements

- PHP 8.3+
- Laravel 11, 12 or 13
- Optional: Livewire 3 or 4, Filament 4 or 5

## Installation

```bash
composer require usamamuneerchaudhary/budgie
```

Optionally publish the config:

```bash
php artisan vendor:publish --tag="budgie-config"
```

## Quick start

**1. Mark the code you care about.** Use `duplicates: 0` for anything that lists records, and a bare `#[Budgie]` for everything else:

```php
#[Budgie(duplicates: 0)]
class ListOrders extends ListRecords {}   // a Filament page

#[Budgie]
class SyncInvoices implements ShouldQueue {}
```

**2. Record the baseline** by running your tests once with recording on:

```bash
BUDGIE_RECORD=true vendor/bin/pest
```

This writes `budgie-baseline.json` with what each budgeted route, component, job and command actually spends today.

**3. Commit the file.** From now on, code that runs more queries than its baseline (plus a small tolerance) fails the test that exercised it. If a change is intended, re-record and commit. The new numbers show up in the PR diff for review.

To see where you stand, run `php artisan budgie:coverage`.

## The metrics

| Limit | What it caps | Baselined? |
|---|---|---|
| `duplicates` | How many times the same query *shape* may repeat. `0` means every query runs once, which catches N+1s. Queries that differ only by their values (`where id = 1` vs `where id = 2`) share a shape. | yes, held exactly |
| `queries` | Number of SQL queries | yes, with tolerance |
| `http` | Outgoing requests made with Laravel's `Http` client | yes, held exactly |
| `logs` | Log entries written | yes, with tolerance |
| `exceptions` | Exceptions reported by the exception handler, including `report($e)` in a `catch`. Exceptions you `dontReport` or throttle aren't counted, so this is what actually reaches Sentry, Nightwatch or Flare. | yes, held exactly |
| `events` | An **estimate** of the monitoring events the scope produces: queries, outgoing HTTP, logs, exceptions, cache operations, mail, notifications and queued jobs. That's roughly what Laravel Nightwatch bills. | yes, with tolerance |
| `ms` | Wall-clock time in milliseconds | no (too noisy), so only when you set it |

A limit you set on the code always wins. A limit you leave out is filled from the baseline.

### Finding the line

A failure names the line in your app behind it: where a query is repeated, or the log entry, exception or request that broke the limit. Time and event limits have no single line, so they do not show one. Compiled Blade views are traced back to the template, and Livewire 4 single-file components to the file you wrote. Frames in `vendor/` are skipped, so if a package runs the query you get the line of yours that called it, or no line when none of your code was involved.

The stack is only read when a query repeats, not for every query. Turn it off with `BUDGIE_TRACE=false`.

### Framework queries

The queries of Laravel's own database cache, session and queue drivers are not counted. Tests usually run with the array and sync drivers, so counting them would put production over a baseline you recorded in tests. Set `ignore_framework_queries` to `false` to count them. Only drivers you use are skipped: if your queue runs on Redis and you have a `jobs` table of your own, its queries still count.

## Keeping Nightwatch and Sentry under quota

Monitoring services bill per event. Laravel Nightwatch records every query, log entry, exception, outgoing request, cache operation, mail, notification and queued job as an event. Sentry bills per error, and its logs and spans count too. When you run out, ingestion pauses for the rest of the month, so a single chatty code path can leave you blind.

The usual causes are code changes, not traffic:

- **An N+1.** 25 lazy-loaded authors is 26 query events per request instead of 2.
- **Logging inside a loop.** An import that logs every row writes 10,000 log events per run.
- **`report($e)` inside a loop.** One misconfigured provider reports an error on every request.

Budgie catches these in CI, before they ship:

```php
#[Budgie(duplicates: 0, logs: 5, exceptions: 0)]
class ImportProducts implements ShouldQueue {}

#[Budgie]   // baseline: no more logs, exceptions or events than today
class CommandPalette extends Component {}
```

```
Budgie: Route [GET /checkout (CheckoutController)] went over budget
  - events: 48 / 23 (+25), baseline 18 + 5 tolerance
      queries 31, logs 12, cache 4, jobs 1
```

The `events` breakdown shows where the volume comes from. A baseline diff in the PR shows a route or job getting noisier before it ships.

Budgie doesn't drop or sample what you send; it stops the code changes that cause floods. For a hard ceiling in production, use the providers' own controls alongside it:

- **Nightwatch:** sample rates (`NIGHTWATCH_REQUEST_SAMPLE_RATE`), `Nightwatch::rejectQueries()` and other filters, and the `IngestingEvents` event for a hard cap.
- **Sentry:** `sample_rate` and `traces_sample_rate`, spike protection, and per-key rate limits.
- **Laravel:** exception throttling in `bootstrap/app.php`, for example `$exceptions->throttle(fn (Throwable $e) => Limit::perMinute(10))`.

## Baselines

```bash
BUDGIE_RECORD=true vendor/bin/pest          # record or refresh everything the suite touches
BUDGIE_RECORD=true vendor/bin/pest --filter=Orders   # refresh only what these tests touch
```

- **What gets recorded.** Every budgeted target (anything with `#[Budgie]`, a `->budgie()` route, or a config or panel default) that ran during the suite. Budgie keeps the highest value seen across all tests.
- **Partial runs are safe.** Targets a run didn't touch keep their existing entries.
- **Set `BUDGIE_RECORD` on the command line, not in `.env`.** Left in `.env`, every test run records a new baseline instead of checking against it. Outside of tests it does nothing.
- **Run recording without `--parallel`.** Parallel workers would each write their own view of the same targets.
- **Recording doesn't enforce baselines**, so you can always re-record. Fixed limits like `duplicates: 0` are still enforced while recording.
- **Tolerance.** By default, queries may go up to the baseline plus `max(2, 10%)`. Duplicates and HTTP calls must stay at their baseline exactly. You can change this in `budgie.baseline.tolerance`.
- **Production uses the same file.** Deploy it with your code, and production alerts then mean "worse than the baseline" rather than "over a number someone guessed".
- **A broken file fails loudly.** If a merge leaves the baseline file unreadable, tests that rely on it and `budgie:coverage` fail instead of passing without a baseline. In production Budgie reports it once and carries on.
- **Targets are keyed** by route (`GET /orders (OrderController@index)`), component or job class, or command name. Livewire 4 single-file components are keyed by their component name (`pages::orders`). If you rename a route or class, re-record.

A bare `#[Budgie]` with no recorded baseline yet enforces nothing. `budgie:coverage` flags it as "nothing enforced yet" until you record.

## Scaling check

This is the most direct N+1 test there is: run the same code with a little data and with more data, and fail if the number of queries grows.

```php
use Usamamuneerchaudhary\Budgie\Facades\Budgie;

it('lists orders without N+1 queries', function () {
    Budgie::assertScales(
        seed: fn (int $size) => Order::factory($size)->create(),
        run: fn () => $this->get('/orders')->assertOk(),
    );
});
```

```
Budgie: [scaling check] runs more queries as the data grows (likely N+1)
  - size 5: 6 queries
  - size 25: 26 queries (+20)
  Most repeated at size 25: select * from "customers" where "customers"."id" = ? limit ? (ran 25 times)
  at resources/views/orders/index.blade.php:12
```

- Each size runs inside a database transaction that is rolled back, so the sizes don't add up and your test data is left as it was.
- `sizes:` defaults to `[5, 25]`. `tolerance:` allows a few extra queries at the larger size, for example a paginator that only shows page links past a threshold. `target:` names the check in the message.
- Other budgets are paused while it measures, so the only failure you'll see here is the scaling one.
- It works with anything: HTTP tests, `Livewire::test(...)->call(...)`, jobs or plain service calls.

## Use cases

- **A Filament table column that bypasses eager loading.** `->state(fn ($record) => $record->customer->company->name)` runs 2 queries per row on every page, sort and filter. `BudgiePlugin::make()->pageBudget(duplicates: 0)` covers every page in the panel, and the existing list-page test fails in the PR.
- **Livewire filters that query per keystroke.** A `wire:model.live` search plus `$product->reviews()->avg('rating')` in the card is one query per product per roundtrip. A class budget on the component covers every roundtrip, not just the first page load.
- **A model accessor that breaks every endpoint.** `$appends = ['avatar_url']` that lazy loads `profile` slows down every response containing users. With `'routes' => true` and a baseline, one test run lists every affected route.
- **Performance review in the PR.** The committed baseline makes "the dashboard went from 8 to 31 queries" a visible line in the diff.
- **Third-party APIs called in a loop.** `#[Budgie(http: 3)]` on a sync job fails on the fourth call, before you hit the provider's rate limit or bill.
- **Fine on staging, slow for your biggest customer.** `Budgie::assertScales()` fails when the query count grows with the data, which a 3-row test fixture never shows.
- **Monitoring quota burned by one code path.** `logs`, `exceptions` and `events` budgets stop the loop that logs or reports on every row.
- **The path no test covers.** Sampled production checks and the Filament widgets surface the worst offender from real traffic.

What it doesn't solve: a single slow query (use `EXPLAIN` or Pulse's slow-query card), frontend performance, or load testing.

## Where budgets go

### Controllers

Put the attribute on a method, or on the class to cover every action. A method attribute is layered on top of the class one:

```php
#[Budgie(duplicates: 0)]
class ReportController
{
    public function monthly() { /* ... */ }      // duplicates: 0 + baseline

    #[Budgie(http: 1)]
    public function export() { /* ... */ }       // duplicates: 0, at most 1 HTTP call + baseline
}
```

Attributes on parent classes are inherited, so a `#[Budgie]` on a base controller covers every controller that extends it.

### Routes

For closures, or when you'd rather keep budgets in your routes file:

```php
Route::get('/health', fn () => ...)->budgie();               // baseline only
Route::get('/orders', [OrderController::class, 'index'])->budgie(duplicates: 0);
```

### Livewire components and actions

A **class** budget covers the component for one request: mount (or hydrate), every action and property update, and the render. It applies to the initial page load and to every roundtrip after it (`wire:click`, `wire:model.live`, polling):

```php
#[Budgie(duplicates: 0)]
class OrdersTable extends Component
{
    #[Budgie]   // this action gets its own baseline too
    public function archive(int $id) { /* ... */ }
}
```

Full-page components are checked against the component budget, so they aren't counted twice under a route budget as well.

### Filament

Filament pages and widgets are Livewire components, so `#[Budgie]` works on them directly. To cover a whole panel at once, register the plugin:

```php
use Usamamuneerchaudhary\Budgie\Filament\BudgiePlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugins([
            BudgiePlugin::make()
                ->pageBudget(duplicates: 0)   // every page: no N+1, and no worse than its baseline
                ->widgetBudget(),             // every widget: no worse than its baseline
        ]);
}
```

An attribute on a page still wins over the panel default. In tests, `Livewire::test(ListOrders::class)` uses the default panel's budgets. For a page in another panel, call `Filament::setCurrentPanel('app')` first.

### Queued jobs and Artisan commands

```php
#[Budgie]
class SyncInvoices implements ShouldQueue { /* ... */ }

class PruneSessions extends Command
{
    #[Budgie(duplicates: 0)]
    public function handle(): int { /* ... */ }
}
```

The attribute also works on queued listeners, notifications and mailables: put it on the class that implements `ShouldQueue`.

> In tests, Laravel only fires command events when your test case uses the `Illuminate\Foundation\Testing\WithConsoleEvents` trait. Add it wherever you want command budgets enforced or recorded.

### Defaults for everything

```php
// config/budgie.php
'defaults' => [
    'routes' => true,                      // every route: no worse than its baseline
    'livewire' => ['duplicates' => 0],     // every component: no N+1, plus its baseline
    'jobs' => null,                        // off
    'commands' => null,
],
```

Package routes (Telescope, Horizon, Livewire's own endpoints and others) are never given a default. `except.routes` and `except.commands` let you exclude more.

## In your tests

Budgie throws whenever it's running under tests (`APP_ENV=testing`), so your **existing** feature tests start enforcing budgets as soon as the package is installed. If a budget is breached during an HTTP request, the exception is raised once the request finishes, so your app's exception handler can't swallow it.

To measure or assert on a specific block of code:

```php
use Usamamuneerchaudhary\Budgie\Facades\Budgie;

$report = Budgie::measure(fn () => $this->get('/orders'));
expect($report->duplicates())->toBe(0);

Budgie::assertWithin(fn () => $service->rebuild(), duplicates: 0, exceptions: 0);
expect($report->logs)->toBe(0);
expect($report->events())->toBeLessThan(20);   // and $report->eventBreakdown() shows the parts

Budgie::withoutBudgets(fn () => $this->seedHugeDataset());
```

Scopes nest. An outer scope also counts what its inner scopes spend: a route budget includes the Livewire components it renders.

## Coverage in CI

```bash
php artisan budgie:coverage               # everything, with its limits, baseline and source
php artisan budgie:coverage --uncovered   # only what has nothing enforced
php artisan budgie:coverage --strict      # don't count config or panel defaults
php artisan budgie:coverage --min=80      # exit 1 below 80%
php artisan budgie:coverage --json
```

An entry counts as covered when something is actually enforced on it: a fixed limit or a recorded baseline. Routes are read from the router. Livewire components, jobs and commands are found by scanning `coverage.paths` (default: `app`). Livewire 4 single-file components are compiled from Blade, so the scan doesn't list them. A full-page component is listed once, under its route. Classes that can't be loaded, for example because an optional package is missing, are skipped and named.

Add it to your pipeline, for example as an inline step in [Slipway](https://github.com/usamamuneerchaudhary/laravel-slipway):

```php
'stages' => [
    'test' => [
        'steps' => [
            'pest',
            ['run' => 'php artisan budgie:coverage --min=80', 'name' => 'Budget coverage'],
        ],
    ],
],
```

## In production

Outside of tests, Budgie never throws by default. When a budget or baseline is breached, it:

1. dispatches `Usamamuneerchaudhary\Budgie\Events\BudgetExceeded` (listen for it to send alerts to Slack, PagerDuty or anywhere else),
2. logs a warning (`budgie.log`),
3. records the breach in the database, if `budgie.store.enabled` is on.

None of this can break a request: if a listener, the log channel or the database fails, Budgie reports the exception and the response goes out as normal.

A target that keeps going over on the same metrics is reported once a minute, not on every hit, so a busy route doesn't flood your logs. Change the window with `BUDGIE_THROTTLE` (seconds, `0` reports every breach). It uses your default cache store.

Use `BUDGIE_SAMPLE_RATE` to check only a fraction of requests, for example `0.1` for 10%.

URLs are recorded without their query string, and tokens in the path are masked (`/reset/{token}`), so reset links and signed URLs don't end up in your logs.

### Recording breaches and the Filament widgets

```bash
php artisan vendor:publish --tag="budgie-migrations"
php artisan migrate
```

```dotenv
BUDGIE_STORE=true
BUDGIE_SAMPLE_RATE=0.1
```

With storage on, `BudgiePlugin` adds two widgets to the panel dashboard. Both show breaches from the current environment.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/usamamuneerchaudhary/budgie/main/art/filament/widgets-dark.png">
  <img alt="The Budgie stats and Budget breaches widgets on a Filament dashboard" src="https://raw.githubusercontent.com/usamamuneerchaudhary/budgie/main/art/filament/widgets-light.png" width="100%">
</picture>

- **Budgie stats**: recorded breaches in the last 24 hours with the day-over-day trend, how many targets went over budget this week, and the worst offender.
- **Budget breaches**: a searchable table of recent breaches, including the most repeated query and the line that caused it. Filter it by kind or by environment.

By default everyone who can open the dashboard sees them. They list targets and URLs from every user of your app, so restrict them on panels that customers can open:

```php
BudgiePlugin::make()->authorize(fn (): bool => auth()->user()?->is_admin ?? false)
```

Prefer to place the widgets yourself? Use `->dashboardWidgets(false)` and add `BudgieStatsWidget` and `BudgieBreachesWidget` wherever you like.

Old breaches are removed by Laravel's `model:prune` (default: older than 14 days). Schedule it:

```php
Schedule::command('model:prune', ['--model' => [\Usamamuneerchaudhary\Budgie\Models\Breach::class]])->daily();
```

## Configuration

Main options in `config/budgie.php`:

| Key | Default | |
|---|---|---|
| `enabled` | `true` | Master switch for enforcement (`BUDGIE_ENABLED`). `measure()` and `assertWithin()` keep working |
| `throw` | `null` | `null` throws in tests only. Set `true`/`false` to force (`BUDGIE_THROW`) |
| `trace` | `true` | Name the file and line behind a breach (`BUDGIE_TRACE`) |
| `baseline.enabled` | `true` | Enforce recorded baselines (`BUDGIE_BASELINE`) |
| `baseline.record` | `false` | Record baselines on this test run (`BUDGIE_RECORD`) |
| `baseline.path` | `budgie-baseline.json` | Where the baseline file lives |
| `baseline.tolerance.*` | queries and logs `max(2, 10%)`, events `max(5, 10%)`; duplicates, http and exceptions exact | How much worse than the baseline is allowed |
| `sample_rate` | `1.0` | Fraction of scopes checked outside tests |
| `throttle` | `60` | Seconds before the same breach is reported again outside tests (`BUDGIE_THROTTLE`) |
| `watch.*` | `true` | Turn off where budgets apply (routes, livewire, jobs, commands) or what gets counted (http, logs, exceptions, events) |
| `defaults.*` | `null` | Default budgets per kind: `true` (baseline only) or limits |
| `except.routes` / `except.commands` | framework tools | Never apply defaults here |
| `connections` | `null` | Only count queries on these connections |
| `ignore_framework_queries` | `true` | Skip Laravel's own database cache, session and queue queries |
| `ignore_queries` | Budgie, Telescope, Pulse tables | Lowercased SQL patterns that are never counted |
| `log.*` | on, `warning` | Log channel and level for breaches |
| `store.*` | off | Database recording for the Filament widgets |

## Testing

```bash
composer test
composer analyse
composer format
```

## Changelog

See [CHANGELOG](CHANGELOG.md).

## Security

See [SECURITY](SECURITY.md) for how to report a vulnerability.

## License

The MIT License (MIT). See [License File](LICENSE.md).
