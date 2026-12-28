<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;
use Usamamuneerchaudhary\Budgie\Baseline\Baseline;
use Usamamuneerchaudhary\Budgie\Baseline\BaselineRecorder;
use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;
use Usamamuneerchaudhary\Budgie\Events\BudgetExceeded;
use Usamamuneerchaudhary\Budgie\Exceptions\BudgetExceededException;
use Usamamuneerchaudhary\Budgie\Exceptions\InvalidBaselineException;
use Usamamuneerchaudhary\Budgie\Exceptions\ScalingException;
use Usamamuneerchaudhary\Budgie\Models\Breach;
use Usamamuneerchaudhary\Budgie\Support\FrameworkQueries;
use Usamamuneerchaudhary\Budgie\Support\Origin;
use Usamamuneerchaudhary\Budgie\Support\PendingOrigin;

final class BudgieManager
{
    /** @var array<int, Meter> */
    private array $meters = [];

    private bool $paused = false;

    private ?bool $enabledOverride = null;

    /** Whether an HTTP request is being handled; breaches inside one are raised when it ends. */
    private bool $inRequest = false;

    /** @var list<BudgetExceededException> */
    private array $pending = [];

    private ?InvalidBaselineException $invalidBaseline = null;

    /** @var list<string> */
    private array $frameworkTables = [];

    /**
     * Create the manager that meters scopes and enforces their budgets.
     */
    public function __construct(
        private readonly Application $app,
        private readonly Config $config,
        private readonly BudgetResolver $resolver,
        private readonly Baseline $baseline,
    ) {}

    /**
     * The recorded baseline that budgets are held to.
     */
    public function baseline(): Baseline
    {
        return $this->baseline;
    }

    /**
     * The resolver that works out which budget applies to a piece of code.
     */
    public function resolver(): BudgetResolver
    {
        return $this->resolver;
    }

    /**
     * Whether budgets are enforced right now.
     */
    public function enabled(): bool
    {
        return $this->enabledOverride ?? (bool) $this->config->get('budgie.enabled', true);
    }

    /**
     * Switch budgets on, whatever the config says.
     */
    public function enable(): void
    {
        $this->enabledOverride = true;
    }

    /**
     * Switch budgets off, whatever the config says.
     */
    public function disable(): void
    {
        $this->enabledOverride = false;
    }

    /**
     * Run a callback with budget enforcement switched off.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function withoutBudgets(callable $callback): mixed
    {
        $previous = $this->enabledOverride;
        $this->enabledOverride = false;

        try {
            return $callback();
        } finally {
            $this->enabledOverride = $previous;
        }
    }

    /**
     * Start metering a scope. Returns null when Budgie is off or this scope
     * was not picked by production sampling.
     *
     * @param  array<string, mixed>  $context
     */
    public function start(ScopeKind $kind, string $target, Budget $budget, array $context = []): ?Meter
    {
        if (! $this->enabled() || ! $this->sampled()) {
            return null;
        }

        return $this->track(new Meter($kind, $target, $this->withBaseline($target, $budget), $context));
    }

    /**
     * Fill open limits from the baseline. An unreadable baseline fails the tests
     * that rely on it; in production it is reported once and then skipped.
     */
    private function withBaseline(string $target, Budget $budget): Budget
    {
        if ($this->invalidBaseline !== null) {
            return $budget;
        }

        try {
            return $this->baseline->apply($target, $budget);
        } catch (InvalidBaselineException $exception) {
            if ($this->shouldThrow() && ! $this->inRequest) {
                throw $exception;
            }

            $this->invalidBaseline = $exception;

            if (! $this->shouldThrow()) {
                $this->quietly(static fn () => report($exception));
            }

            return $budget;
        }
    }

    /**
     * Stop a meter, enforce its budget and return the report.
     */
    public function finish(Meter $meter): Report
    {
        $this->forget($meter);
        $report = $meter->stop();

        if ($this->baseline->recording() && $report->kind !== ScopeKind::Manual) {
            BaselineRecorder::observe($this->baseline->path(), $report);
        }

        if ($report->failed()) {
            $this->handleBreach($report);
        }

        return $report;
    }

    /**
     * Stop a meter without enforcing it (the scope failed for another reason).
     */
    public function discard(Meter $meter): void
    {
        $this->forget($meter);
        $meter->stop();
    }

    /**
     * Measure a block of code. Nothing is enforced: inspect the returned report.
     *
     *     $report = Budgie::measure(fn () => $this->get('/orders'));
     *     expect($report->queries)->toBeLessThan(10);
     */
    public function measure(callable $callback, ?Budget $budget = null, string $target = 'measured block'): Report
    {
        $meter = $this->track(new Meter(ScopeKind::Manual, $target, $budget ?? new Budget));

        try {
            $callback();
        } finally {
            $this->forget($meter);
        }

        return $meter->stop();
    }

    /**
     * Measure a block of code and throw when it goes over the given limits.
     */
    public function assertWithin(
        callable $callback,
        ?int $queries = null,
        ?int $duplicates = null,
        ?int $ms = null,
        ?int $http = null,
        ?int $logs = null,
        ?int $exceptions = null,
        ?int $events = null,
        string $target = 'measured block',
    ): Report {
        $report = $this->measure($callback, Budget::make($queries, $duplicates, $ms, $http, $logs, $exceptions, $events), $target);

        if ($report->failed()) {
            throw new BudgetExceededException($report);
        }

        return $report;
    }

    /**
     * Run the same code against growing amounts of data and fail if the number
     * of queries grows with it. No numbers to pick: constant is the target.
     *
     *     Budgie::assertScales(
     *         seed: fn (int $size) => Post::factory($size)->create(),
     *         run: fn () => $this->get('/posts')->assertOk(),
     *     );
     *
     * Each size runs inside a database transaction that is rolled back, so the
     * sizes don't add up and your test data is left as it was.
     *
     * @param  callable(int): mixed  $seed  creates `$size` records
     * @param  callable(): mixed  $run  the code under test
     * @param  list<int>  $sizes  data sizes to compare, smallest first
     * @param  int  $tolerance  how many extra queries the largest size may run
     * @return non-empty-array<int, Report> size => report
     */
    public function assertScales(
        callable $seed,
        callable $run,
        array $sizes = [5, 25],
        int $tolerance = 0,
        ?string $connection = null,
        string $target = 'scaling check',
    ): array {
        $sorted = $sizes;
        sort($sorted);

        if (count($sizes) < 2 || $sorted !== $sizes || count(array_unique($sizes)) !== count($sizes) || min($sizes) < 1) {
            throw new InvalidArgumentException('Budgie: assertScales() needs at least two different, ascending, positive sizes.');
        }

        /** @var ConnectionInterface $db */
        $db = $this->app->make('db')->connection($connection);
        $reports = [];

        foreach ($sizes as $size) {
            $db->beginTransaction();

            try {
                $seed($size);
                $reports[$size] = $this->withoutBudgets(fn (): Report => $this->measure($run, null, $target));
            } finally {
                $db->rollBack();
            }
        }

        $first = reset($reports);
        $last = end($reports);

        if ($last->queries > $first->queries + $tolerance) {
            throw new ScalingException($target, $reports, $tolerance);
        }

        return $reports;
    }

    /**
     * Count a query against every active scope, unless it is ignored.
     */
    public function recordQuery(QueryExecuted $event): void
    {
        if ($this->paused || $this->meters === [] || ! $this->shouldCount($event)) {
            return;
        }

        $origin = $this->pendingOrigin();

        foreach ($this->meters as $meter) {
            $meter->recordQuery($event->sql, (float) $event->time, $origin);
        }
    }

    /**
     * Count one monitored activity (http, logs, exceptions, cache, mail,
     * notifications, jobs) against every active scope.
     */
    public function record(string $activity, ?Throwable $exception = null): void
    {
        if ($this->paused || $this->meters === []) {
            return;
        }

        $origin = $this->pendingOrigin($exception);

        foreach ($this->meters as $meter) {
            $meter->record($activity, $origin);
        }
    }

    /**
     * A lazy pointer to the app code that is running, or that threw the given
     * exception. Null when budgie.trace is off.
     */
    private function pendingOrigin(?Throwable $exception = null): ?PendingOrigin
    {
        if (! $this->config->get('budgie.trace', true)) {
            return null;
        }

        return new PendingOrigin(static fn (): ?Origin => $exception === null ? Origin::current() : Origin::ofException($exception));
    }

    /**
     * Count an outgoing HTTP request against every active scope.
     */
    public function recordHttp(): void
    {
        $this->record('http');
    }

    /**
     * The meters that are running right now.
     *
     * @return list<Meter>
     */
    public function activeMeters(): array
    {
        return array_values($this->meters);
    }

    /**
     * Drop every active meter without enforcing it.
     */
    public function flush(?ScopeKind $kind = null): void
    {
        foreach ($this->meters as $id => $meter) {
            if ($kind === null || $meter->kind === $kind) {
                unset($this->meters[$id]);
                $meter->stop();
            }
        }
    }

    /**
     * Whether a breach throws. Defaults to true in tests and false everywhere else.
     */
    public function shouldThrow(): bool
    {
        $throw = $this->config->get('budgie.throw');

        return $throw === null ? $this->app->runningUnitTests() : (bool) $throw;
    }

    /**
     * Dispatch, log and store a breach, then throw it where breaches throw.
     */
    private function handleBreach(Report $report): void
    {
        $this->quietly(function () use ($report): void {
            if ($this->throttled($report)) {
                return;
            }

            $this->quietly(fn () => $this->app->make(Dispatcher::class)->dispatch(new BudgetExceeded($report)));
            $this->quietly(fn () => $this->log($report));
            $this->quietly(fn () => $this->store($report));
        });

        if (! $this->shouldThrow()) {
            return;
        }

        $exception = new BudgetExceededException($report);

        // Inside an HTTP request the exception would be swallowed by the exception
        // handler or wrapped by a view. Raise it once the request has been handled.
        if ($this->inRequest) {
            $this->pending[] = $exception;

            return;
        }

        throw $exception;
    }

    /**
     * Run Budgie's own bookkeeping without counting it. Anything it throws is
     * reported, never passed on: a broken alert must not break the app.
     */
    private function quietly(callable $callback): void
    {
        $wasPaused = $this->paused;
        $this->paused = true;

        try {
            $callback();
        } catch (Throwable $exception) {
            try {
                report($exception);
            } catch (Throwable) {
                return;
            }
        } finally {
            $this->paused = $wasPaused;
        }
    }

    /**
     * Whether this target already reported the same kind of breach within the
     * throttle window. Never throttles in tests, or when the cache is down.
     */
    private function throttled(Report $report): bool
    {
        $seconds = (int) $this->config->get('budgie.throttle', 60);

        if ($seconds <= 0 || $this->app->runningUnitTests()) {
            return false;
        }

        $metrics = array_map(static fn (Violation $violation): string => $violation->metric, $report->violations());
        $key = 'budgie:breach:'.sha1($report->kind->value.'|'.$report->target.'|'.implode(',', $metrics));

        try {
            return ! $this->app->make(Cache::class)->add($key, true, $seconds);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Start holding breaches back until the request has been handled.
     *
     * @internal Called by the route integration when a request starts.
     */
    public function beginRequest(): void
    {
        // A request that died with an uncaught exception never reached endRequest();
        // its breaches went down with it, so start clean.
        $this->inRequest = true;
        $this->pending = [];
        $this->invalidBaseline = $this->shouldThrow() ? null : $this->invalidBaseline;
    }

    /**
     * @internal Called by the route integration once a request has been handled.
     * Throws the first breach recorded during the request, if any, or the
     * unreadable baseline that kept its budgets from being checked.
     */
    public function endRequest(): void
    {
        $this->inRequest = false;

        if ($this->invalidBaseline !== null && $this->shouldThrow()) {
            $invalidBaseline = $this->invalidBaseline;
            $this->invalidBaseline = null;
            $this->pending = [];

            throw $invalidBaseline;
        }

        if ($this->pending === []) {
            return;
        }

        $pending = $this->pending;
        $this->pending = [];

        throw BudgetExceededException::fromMany($pending);
    }

    /**
     * Write a breach to the configured log channel.
     */
    private function log(Report $report): void
    {
        if (! $this->config->get('budgie.log.enabled', true)) {
            return;
        }

        /** @var string|null $channel */
        $channel = $this->config->get('budgie.log.channel');
        $level = (string) $this->config->get('budgie.log.level', 'warning');

        Log::channel($channel)->log($level, $report->summary(), $report->toArray());
    }

    /**
     * Save a breach to the database when storing is enabled.
     */
    private function store(Report $report): void
    {
        if (! $this->config->get('budgie.store.enabled', false)) {
            return;
        }

        Breach::fromReport($report, $this->app->environment());
    }

    /**
     * Whether sampling picks this scope. Tests always measure everything.
     */
    private function sampled(): bool
    {
        if ($this->app->runningUnitTests()) {
            return true;
        }

        $rate = (float) $this->config->get('budgie.sample_rate', 1.0);

        if ($rate >= 1.0) {
            return true;
        }

        return $rate > 0.0 && (mt_rand() / mt_getrandmax()) < $rate;
    }

    /**
     * Whether a query counts, going by its connection, Laravel's own tables and the ignore list.
     */
    private function shouldCount(QueryExecuted $event): bool
    {
        /** @var list<string>|null $connections */
        $connections = $this->config->get('budgie.connections');

        if (is_array($connections) && $connections !== [] && ! in_array($event->connectionName, $connections, true)) {
            return false;
        }

        if (FrameworkQueries::matches($event->sql, $this->frameworkTables, $event->connection->getTablePrefix())) {
            return false;
        }

        /** @var list<string> $ignore */
        $ignore = (array) $this->config->get('budgie.ignore_queries', []);

        return $ignore === [] || ! Str::is($ignore, strtolower($event->sql));
    }

    /**
     * Start feeding a meter. The first one also refreshes the list of framework
     * tables, so it is not worked out again for every query.
     */
    private function track(Meter $meter): Meter
    {
        if ($this->meters === []) {
            $this->frameworkTables = $this->config->get('budgie.ignore_framework_queries', true)
                ? FrameworkQueries::tables($this->config)
                : [];
        }

        $this->meters[spl_object_id($meter)] = $meter;

        return $meter;
    }

    /**
     * Stop feeding a meter.
     */
    private function forget(Meter $meter): void
    {
        unset($this->meters[spl_object_id($meter)]);
    }
}
