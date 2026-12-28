<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Usamamuneerchaudhary\Budgie\Report;

/**
 * Dispatched whenever a scope goes over its budget, in every environment.
 * Listen for it to page someone, post to Slack or feed your own metrics.
 */
final class BudgetExceeded
{
    use Dispatchable;

    /**
     * Carry the report of the scope that went over budget.
     */
    public function __construct(public readonly Report $report) {}
}
