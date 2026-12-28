<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie;

use Illuminate\Support\Str;
use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;
use Usamamuneerchaudhary\Budgie\Support\Origin;

/**
 * What a scope spent, compared against its budget.
 */
final readonly class Report
{
    /**
     * Hold what a scope spent, along with the budget it had.
     *
     * @param  array<string, int>  $shapes  query shape => times it ran, most repeated first
     * @param  array<string, mixed>  $context
     * @param  array<string, int>  $activity  other monitored activity: cache, mail, notifications, jobs
     * @param  array<string, Origin>  $repeatedAt  query shape => where it was repeated
     * @param  array<string, Origin>  $exceededAt  metric => what took it over its limit
     */
    public function __construct(
        public ScopeKind $kind,
        public string $target,
        public Budget $budget,
        public int $queries,
        public float $queryTimeMs,
        public float $ms,
        public int $http,
        public array $shapes,
        public array $context = [],
        public int $logs = 0,
        public int $exceptions = 0,
        public array $activity = [],
        public array $repeatedAt = [],
        public array $exceededAt = [],
    ) {}

    /**
     * Estimated monitoring events: everything an APM such as Laravel Nightwatch
     * records as its own event (queries, outgoing HTTP, logs, exceptions, cache
     * operations, mail, notifications, queued jobs). An estimate: each service
     * counts slightly differently, but it moves with your real usage.
     */
    public function events(): int
    {
        return $this->queries + $this->http + $this->logs + $this->exceptions + array_sum($this->activity);
    }

    /**
     * What the events estimate is made of.
     *
     * @return array<string, int> what the events estimate is made of, non-zero parts only
     */
    public function eventBreakdown(): array
    {
        return array_filter([
            'queries' => $this->queries,
            'http' => $this->http,
            'logs' => $this->logs,
            'exceptions' => $this->exceptions,
            ...$this->activity,
        ]);
    }

    /**
     * What this scope spent on a metric.
     */
    public function actual(string $metric): int|float
    {
        return match ($metric) {
            'queries' => $this->queries,
            'duplicates' => $this->duplicates(),
            'ms' => round($this->ms),
            'http' => $this->http,
            'logs' => $this->logs,
            'exceptions' => $this->exceptions,
            'events' => $this->events(),
            default => 0,
        };
    }

    /**
     * How many times the most repeated query shape ran beyond its first run.
     */
    public function duplicates(): int
    {
        return $this->shapes === [] ? 0 : max(0, max($this->shapes) - 1);
    }

    /**
     * The shape of the query that ran most often, or null when none ran.
     */
    public function mostRepeatedQuery(): ?string
    {
        $shape = array_key_first($this->shapes);

        return $shape === null ? null : (string) $shape;
    }

    /**
     * Every limit that was exceeded, with what is behind it.
     *
     * @return list<Violation>
     */
    public function violations(): array
    {
        $violations = [];

        foreach ($this->budget->toArray() as $metric => $limit) {
            $actual = $this->actual($metric);

            if ($actual <= $limit) {
                continue;
            }

            $violations[] = new Violation(
                $metric,
                $limit,
                $actual,
                $this->detailFor($metric),
                $metric === 'ms' ? null : ($this->budget->baselines[$metric] ?? null),
                $this->originFor($metric),
            );
        }

        return $violations;
    }

    /**
     * Where to look first, as "path:line". Null when nothing in the app stands
     * out, for example for time, or when only a package was involved.
     */
    public function originFor(string $metric): ?string
    {
        $origin = match ($metric) {
            'duplicates' => $this->repeatedAt[(string) $this->mostRepeatedQuery()] ?? null,
            'queries' => $this->explainsQueries() ? $this->repeatedAt[(string) $this->mostRepeatedQuery()] ?? null : null,
            default => $this->exceededAt[$metric] ?? null,
        };

        return $origin === null ? null : (string) $origin;
    }

    /**
     * Whether the most repeated query should be shown next to `queries`: when
     * there is one, and `duplicates` has no limit of its own that names it.
     */
    private function explainsQueries(): bool
    {
        return $this->duplicates() > 0 && $this->budget->limit('duplicates') === null;
    }

    /**
     * What is behind a violation, in one line.
     */
    private function detailFor(string $metric): ?string
    {
        return match ($metric) {
            'queries' => $this->explainsQueries() ? sprintf(
                'most repeated: %s ran %d times',
                Str::limit((string) $this->mostRepeatedQuery(), 160),
                $this->duplicates() + 1,
            ) : null,
            'duplicates' => sprintf(
                '%s ran %d times (likely N+1)',
                Str::limit((string) $this->mostRepeatedQuery(), 160),
                $this->duplicates() + 1,
            ),
            'events' => collect($this->eventBreakdown())
                ->map(static fn (int $count, string $part): string => "{$part} {$count}")
                ->implode(', '),
            default => null,
        };
    }

    /**
     * Whether the scope stayed within its budget.
     */
    public function passed(): bool
    {
        return $this->violations() === [];
    }

    /**
     * Whether the scope went over its budget.
     */
    public function failed(): bool
    {
        return ! $this->passed();
    }

    /**
     * The full failure message, with one entry per violation.
     */
    public function summary(): string
    {
        $lines = ["Budgie: {$this->kind->label()} [{$this->target}] went over budget"];

        $violations = $this->violations();

        foreach ($violations as $violation) {
            $lines[] = '  - '.$violation->describe();
        }

        if (array_filter($violations, static fn (Violation $violation): bool => $violation->fromBaseline()) !== []) {
            $lines[] = '  Worse than the recorded baseline. If that is intended, re-record it: BUDGIE_RECORD=true vendor/bin/pest';
        }

        return implode("\n", $lines);
    }

    /**
     * The report as an array, used as log context.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'target' => $this->target,
            'budget' => $this->budget->toArray(),
            'queries' => $this->queries,
            'duplicates' => $this->duplicates(),
            'most_repeated_query' => $this->mostRepeatedQuery(),
            'query_time_ms' => $this->queryTimeMs,
            'ms' => $this->ms,
            'http' => $this->http,
            'logs' => $this->logs,
            'exceptions' => $this->exceptions,
            'events' => $this->events(),
            'activity' => $this->activity,
            'violations' => array_map(static fn (Violation $violation): array => $violation->toArray(), $this->violations()),
            'context' => $this->context,
        ];
    }
}
