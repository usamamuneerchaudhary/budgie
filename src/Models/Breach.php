<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Usamamuneerchaudhary\Budgie\Report;

/**
 * A recorded budget breach. Only written when budgie.store.enabled is true.
 *
 * @property int $id
 * @property string $kind
 * @property string $target
 * @property array<string, int> $budget
 * @property list<array{metric: string, limit: int, actual: int|float, detail: string|null, baseline: int|null, origin?: string|null}> $violations
 * @property int $queries
 * @property int $duplicates
 * @property float $ms
 * @property int $http
 * @property int $logs
 * @property int $exceptions
 * @property int $events
 * @property string|null $most_repeated_query
 * @property string|null $url
 * @property string $environment
 * @property array<string, mixed>|null $context
 * @property Carbon $created_at
 */
class Breach extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /**
     * The table set in budgie.store.table.
     */
    public function getTable(): string
    {
        return (string) config('budgie.store.table', 'budgie_breaches');
    }

    /**
     * The connection set in budgie.store.connection, or the default one.
     */
    public function getConnectionName(): ?string
    {
        /** @var string|null $connection */
        $connection = config('budgie.store.connection');

        return $connection ?? parent::getConnectionName();
    }

    /**
     * Save the breach described by a report.
     */
    public static function fromReport(Report $report, string $environment): self
    {
        $context = $report->context;

        return static::query()->create([
            'kind' => $report->kind->value,
            'target' => Str::limit($report->target, 250, ''),
            'budget' => $report->budget->toArray(),
            'violations' => array_map(static fn ($violation): array => $violation->toArray(), $report->violations()),
            'queries' => $report->queries,
            'duplicates' => $report->duplicates(),
            'ms' => $report->ms,
            'http' => $report->http,
            'logs' => $report->logs,
            'exceptions' => $report->exceptions,
            'events' => $report->events(),
            'most_repeated_query' => $report->mostRepeatedQuery(),
            'url' => isset($context['url']) ? Str::limit((string) $context['url'], 2000, '') : null,
            'environment' => $environment,
            'context' => $context === [] ? null : $context,
        ]);
    }

    /**
     * The metrics that went over, e.g. ["queries", "duplicates"].
     *
     * @return list<string>
     */
    public function violatedMetrics(): array
    {
        return array_column($this->violations, 'metric');
    }

    /**
     * Where to look first, as "path:line". Null for breaches without a location.
     */
    public function origin(): ?string
    {
        foreach ($this->violations as $violation) {
            if (isset($violation['origin'])) {
                return $violation['origin'];
            }
        }

        return null;
    }

    /**
     * Comma-separated list of the metrics that went over, e.g. "queries, duplicates".
     */
    public function metricsOver(): string
    {
        return implode(', ', $this->violatedMetrics());
    }

    /**
     * Breaches older than prune_after_days. Null or zero keeps everything.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $days = (int) config('budgie.store.prune_after_days', 14);

        if ($days <= 0) {
            return static::query()->whereRaw('1 = 0');
        }

        return static::query()->where('created_at', '<', now()->subDays($days));
    }

    /**
     * The attribute casts.
     */
    protected function casts(): array
    {
        return [
            'budget' => 'array',
            'violations' => 'array',
            'context' => 'array',
            'queries' => 'integer',
            'duplicates' => 'integer',
            'ms' => 'float',
            'http' => 'integer',
            'logs' => 'integer',
            'exceptions' => 'integer',
            'events' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
