<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie;

use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;
use Usamamuneerchaudhary\Budgie\Support\Origin;
use Usamamuneerchaudhary\Budgie\Support\PendingOrigin;
use Usamamuneerchaudhary\Budgie\Support\QueryShape;

/**
 * Collects what a single scope (a request, a Livewire action, a job...) spends
 * while it runs. Budgie feeds every active meter; stopping one yields a Report.
 */
final class Meter
{
    /**
     * Activities counted besides queries. http, logs and exceptions have their
     * own limits; the rest only feed the `events` estimate.
     */
    public const ACTIVITIES = ['http', 'logs', 'exceptions', 'cache', 'mail', 'notifications', 'jobs'];

    private int $queries = 0;

    private float $queryTimeMs = 0.0;

    /** @var array<string, int> */
    private array $activity;

    /** @var array<string, int> */
    private array $shapes = [];

    /** @var array<string, Origin> query shape => where it was repeated */
    private array $repeatedAt = [];

    /** @var array<string, Origin> metric => what took it over its limit */
    private array $exceededAt = [];

    private readonly float $startedAt;

    private ?Report $report = null;

    /**
     * Start the clock for a scope.
     *
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly ScopeKind $kind,
        public readonly string $target,
        public readonly Budget $budget,
        public readonly array $context = [],
    ) {
        $this->activity = array_fill_keys(self::ACTIVITIES, 0);
        $this->startedAt = hrtime(true) / 1e6;
    }

    /**
     * Count a query. The first repeat of a shape is where the loop is, so that
     * is the only run whose origin is looked up.
     */
    public function recordQuery(string $sql, float $timeMs, ?PendingOrigin $origin = null): void
    {
        if ($this->report !== null) {
            return;
        }

        $this->queries++;
        $this->queryTimeMs += $timeMs;

        $shape = QueryShape::of($sql);
        $this->shapes[$shape] = ($this->shapes[$shape] ?? 0) + 1;

        if ($this->shapes[$shape] === 2 && ($location = $origin?->resolve()) !== null) {
            $this->repeatedAt[$shape] = $location;
        }
    }

    /**
     * Count an activity, and note where the one that broke the limit came from.
     */
    public function record(string $activity, ?PendingOrigin $origin = null): void
    {
        if ($this->report !== null || ! isset($this->activity[$activity])) {
            return;
        }

        $this->activity[$activity]++;
        $limit = $this->budget->limit($activity);

        if ($limit !== null && $this->activity[$activity] === $limit + 1 && ($location = $origin?->resolve()) !== null) {
            $this->exceededAt[$activity] = $location;
        }
    }

    /**
     * Count an outgoing HTTP request.
     */
    public function recordHttp(): void
    {
        $this->record('http');
    }

    /**
     * Whether the meter has stopped counting.
     */
    public function isStopped(): bool
    {
        return $this->report !== null;
    }

    /**
     * Stop counting and return the report. Later calls return the same one.
     */
    public function stop(): Report
    {
        if ($this->report !== null) {
            return $this->report;
        }

        arsort($this->shapes);

        return $this->report = new Report(
            kind: $this->kind,
            target: $this->target,
            budget: $this->budget,
            queries: $this->queries,
            queryTimeMs: round($this->queryTimeMs, 2),
            ms: round(hrtime(true) / 1e6 - $this->startedAt, 2),
            http: $this->activity['http'],
            shapes: $this->shapes,
            context: $this->context,
            logs: $this->activity['logs'],
            exceptions: $this->activity['exceptions'],
            activity: array_diff_key($this->activity, array_flip(['http', 'logs', 'exceptions'])),
            repeatedAt: $this->repeatedAt,
            exceededAt: $this->exceededAt,
        );
    }
}
