<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Integrations;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Usamamuneerchaudhary\Budgie\BudgieManager;
use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;
use Usamamuneerchaudhary\Budgie\Meter;
use WeakMap;

/**
 * Meters queued jobs whose class has a #[Budgie] attribute (on the class or
 * its handle() method), or every job when a "jobs" default is configured.
 */
final class QueueIntegration
{
    /** @var WeakMap<Job, Meter> */
    private WeakMap $meters;

    /**
     * Create the integration that meters queued jobs.
     */
    public function __construct(private readonly BudgieManager $budgie)
    {
        $this->meters = new WeakMap;
    }

    /**
     * Listen for jobs starting, finishing and failing.
     */
    public function register(Dispatcher $events): void
    {
        $events->listen(JobProcessing::class, function (JobProcessing $event): void {
            $this->start($event->job);
        });

        $events->listen(JobProcessed::class, function (JobProcessed $event): void {
            $this->finish($event->job);
        });

        $events->listen([JobFailed::class, JobExceptionOccurred::class], function (JobFailed|JobExceptionOccurred $event): void {
            $this->discard($event->job);
        });
    }

    /**
     * Start metering a job when it has a budget.
     */
    public function start(Job $job): void
    {
        if (! $this->budgie->enabled()) {
            return;
        }

        $class = self::classOf($job);
        $budget = $this->budgie->resolver()->resolve(ScopeKind::Job, $class, $class === null ? null : 'handle');

        if ($budget === null) {
            return;
        }

        $meter = $this->budgie->start(ScopeKind::Job, $class ?? $job->resolveName(), $budget, [
            'queue' => $job->getQueue(),
            'connection' => $job->getConnectionName(),
        ]);

        if ($meter !== null) {
            $this->meters[$job] = $meter;
        }
    }

    /**
     * Stop metering a job and enforce its budget.
     */
    public function finish(Job $job): void
    {
        $meter = $this->meters[$job] ?? null;

        if ($meter !== null) {
            unset($this->meters[$job]);
            $this->budgie->finish($meter);
        }
    }

    /**
     * Drop the meter of a job that failed, without enforcing its budget.
     */
    public function discard(Job $job): void
    {
        $meter = $this->meters[$job] ?? null;

        if ($meter !== null) {
            unset($this->meters[$job]);
            $this->budgie->discard($meter);
        }
    }

    /**
     * The class a budget belongs to. Queued listeners, notifications and mail
     * run inside a framework job; the display name is the class you wrote.
     *
     * @return class-string|null
     */
    public static function classOf(Job $job): ?string
    {
        $payload = $job->payload();

        foreach ([$payload['displayName'] ?? null, $payload['data']['commandName'] ?? null] as $class) {
            if (is_string($class) && class_exists($class)) {
                return $class;
            }
        }

        return null;
    }
}
