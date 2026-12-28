<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie;

use InvalidArgumentException;

/**
 * An immutable set of limits. A null limit means "no limit for this metric".
 */
final readonly class Budget
{
    /** Every metric a budget can limit, in display order. */
    public const METRICS = ['queries', 'duplicates', 'ms', 'http', 'logs', 'exceptions', 'events'];

    /**
     * Create a budget. Throws when a limit is negative.
     *
     * @param  array<string, int>  $baselines  metric => recorded baseline, for limits that came from a baseline
     */
    public function __construct(
        public ?int $queries = null,
        public ?int $duplicates = null,
        public ?int $ms = null,
        public ?int $http = null,
        public ?int $logs = null,
        public ?int $exceptions = null,
        public ?int $events = null,
        public array $baselines = [],
    ) {
        foreach ($this->toArray() as $metric => $limit) {
            if ($limit < 0) {
                throw new InvalidArgumentException("Budgie: the [{$metric}] limit cannot be negative, [{$limit}] given.");
            }
        }
    }

    /**
     * Create a budget from individual limits.
     */
    public static function make(
        ?int $queries = null,
        ?int $duplicates = null,
        ?int $ms = null,
        ?int $http = null,
        ?int $logs = null,
        ?int $exceptions = null,
        ?int $events = null,
    ): self {
        return new self($queries, $duplicates, $ms, $http, $logs, $exceptions, $events);
    }

    /**
     * Create a budget from an array of limits, or null when it sets none.
     *
     * @param  array<string, mixed>|null  $limits
     */
    public static function fromArray(?array $limits): ?self
    {
        if ($limits === null || $limits === []) {
            return null;
        }

        $budget = self::fromLimits(array_map(
            static fn (mixed $limit): ?int => $limit === null || $limit === '' ? null : (int) $limit,
            array_intersect_key($limits, array_flip(self::METRICS)),
        ));

        return $budget->isEmpty() ? null : $budget;
    }

    /**
     * Layer a more specific budget on top of this one. Limits the override
     * leaves as null are inherited from this budget.
     */
    public function mergeWith(?self $override): self
    {
        if ($override === null) {
            return $this;
        }

        return self::fromLimits($override->toArray() + $this->toArray());
    }

    /**
     * Fill the limits this budget leaves open from a recorded baseline.
     * Limits set on the code always win over the baseline.
     *
     * @param  array<string, int>  $limits  metric => allowed value (baseline + tolerance)
     * @param  array<string, int>  $baselines  metric => recorded baseline
     */
    public function withBaseline(array $limits, array $baselines): self
    {
        $own = $this->toArray();
        $filled = array_diff_key(array_intersect_key($limits, $baselines), $own);

        if ($filled === []) {
            return $this;
        }

        return self::fromLimits($own + $filled, array_intersect_key($baselines, $filled));
    }

    /**
     * Whether the limit for a metric came from a recorded baseline.
     */
    public function fromBaseline(string $metric): bool
    {
        return array_key_exists($metric, $this->baselines);
    }

    /**
     * The limit for a metric, or null when it has none.
     */
    public function limit(string $metric): ?int
    {
        return $this->toArray()[$metric] ?? null;
    }

    /**
     * Whether no limit is set at all.
     */
    public function isEmpty(): bool
    {
        return $this->toArray() === [];
    }

    /**
     * The limits that are set, in display order.
     *
     * @return array<string, int> metric => limit, for the limits that are set
     */
    public function toArray(): array
    {
        $limits = [];

        foreach (self::METRICS as $metric) {
            if ($this->{$metric} !== null) {
                $limits[$metric] = $this->{$metric};
            }
        }

        return $limits;
    }

    /**
     * The limits as readable text, e.g. "queries: 8, duplicates: 0".
     */
    public function describe(): string
    {
        if ($this->isEmpty()) {
            return 'baseline';
        }

        return collect($this->toArray())
            ->map(fn (int $limit, string $metric): string => $this->fromBaseline($metric)
                ? "{$metric}: {$limit} (baseline {$this->baselines[$metric]})"
                : "{$metric}: {$limit}")
            ->implode(', ');
    }

    /**
     * Create a budget from limits keyed by metric.
     *
     * @param  array<string, int|null>  $limits
     * @param  array<string, int>  $baselines
     */
    private static function fromLimits(array $limits, array $baselines = []): self
    {
        return new self(
            queries: $limits['queries'] ?? null,
            duplicates: $limits['duplicates'] ?? null,
            ms: $limits['ms'] ?? null,
            http: $limits['http'] ?? null,
            logs: $limits['logs'] ?? null,
            exceptions: $limits['exceptions'] ?? null,
            events: $limits['events'] ?? null,
            baselines: $baselines,
        );
    }
}
