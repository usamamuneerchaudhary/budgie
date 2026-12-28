<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Exceptions;

use Illuminate\Support\Str;
use RuntimeException;
use Usamamuneerchaudhary\Budgie\Report;

/**
 * Thrown by Budgie::assertScales() when code runs more queries as the amount
 * of data grows: the defining symptom of an N+1.
 */
final class ScalingException extends RuntimeException
{
    /**
     * Build a message showing how the query count grew with each data size.
     *
     * @param  non-empty-array<int, Report>  $reports  data size => what the code spent at that size
     */
    public function __construct(public readonly string $target, public readonly array $reports, public readonly int $tolerance = 0)
    {
        $lines = ["Budgie: [{$target}] runs more queries as the data grows (likely N+1)"];
        $first = null;

        foreach ($reports as $size => $report) {
            $first ??= $report;
            $growth = $report->queries - $first->queries;
            $lines[] = sprintf('  - size %d: %d queries%s', $size, $report->queries, $growth > 0 ? " (+{$growth})" : '');
        }

        $largest = end($reports);
        $query = $largest->mostRepeatedQuery();

        if ($query !== null && $largest->duplicates() > 0) {
            $lines[] = sprintf(
                '  Most repeated at size %d: %s (ran %d times)',
                array_key_last($reports),
                Str::limit($query, 160),
                $largest->duplicates() + 1,
            );

            if ($largest->originFor('duplicates') !== null) {
                $lines[] = '  at '.$largest->originFor('duplicates');
            }
        }

        if ($tolerance > 0) {
            $lines[] = "  Allowed growth: {$tolerance}";
        }

        parent::__construct(implode("\n", $lines));
    }
}
