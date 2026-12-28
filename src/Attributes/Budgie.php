<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Attributes;

use Attribute;
use Usamamuneerchaudhary\Budgie\Budget;

/**
 * Declare a performance budget on a controller, controller method, Livewire
 * component, Livewire action, queued job or Artisan command.
 *
 *     #[Budgie(queries: 8, duplicates: 0)]
 *     public function index() { ... }
 *
 * - queries:    maximum number of SQL queries
 * - duplicates: how many times a single query shape may repeat (0 = each query runs once; catches N+1)
 * - ms:         maximum wall-clock time in milliseconds
 * - http:       maximum number of outgoing requests made with Laravel's HTTP client
 * - logs:       maximum number of log entries written
 * - exceptions: maximum number of exceptions reported (what reaches Sentry, Nightwatch...)
 * - events:     maximum estimated monitoring events (queries, logs, exceptions, HTTP,
 *               cache, mail, notifications, queued jobs: roughly what Nightwatch bills)
 *
 * Leave every limit out and the code is held to its recorded baseline.
 *
 * A method-level attribute is layered on top of the class-level one, so a
 * limit left out on the method is inherited from the class.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class Budgie
{
    /**
     * Declare the limits. Any limit left out is held to its recorded baseline.
     */
    public function __construct(
        public ?int $queries = null,
        public ?int $duplicates = null,
        public ?int $ms = null,
        public ?int $http = null,
        public ?int $logs = null,
        public ?int $exceptions = null,
        public ?int $events = null,
    ) {}

    /**
     * Turn the declared limits into a budget.
     */
    public function toBudget(): Budget
    {
        return Budget::make($this->queries, $this->duplicates, $this->ms, $this->http, $this->logs, $this->exceptions, $this->events);
    }
}
