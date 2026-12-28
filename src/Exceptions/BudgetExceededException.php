<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Exceptions;

use RuntimeException;
use Usamamuneerchaudhary\Budgie\Report;

final class BudgetExceededException extends RuntimeException
{
    /**
     * Build the message from the summary of every breach.
     *
     * @param  list<Report>  $others  further breaches from the same request
     */
    public function __construct(public readonly Report $report, public readonly array $others = [])
    {
        $message = $report->summary();

        foreach ($others as $other) {
            $message .= "\n\n".$other->summary();
        }

        parent::__construct($message);
    }

    /**
     * Combine the breaches of one request into a single exception.
     *
     * @param  non-empty-list<self>  $exceptions
     */
    public static function fromMany(array $exceptions): self
    {
        $first = array_shift($exceptions);

        if ($exceptions === []) {
            return $first;
        }

        return new self($first->report, array_map(static fn (self $exception): Report => $exception->report, $exceptions));
    }
}
