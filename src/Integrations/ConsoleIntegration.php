<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Integrations;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Str;
use Throwable;
use Usamamuneerchaudhary\Budgie\BudgieManager;
use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;
use Usamamuneerchaudhary\Budgie\Meter;

/**
 * Meters Artisan commands whose class has a #[Budgie] attribute (on the class
 * or its handle() method), or every command when a "commands" default is set.
 */
final class ConsoleIntegration
{
    /** @var list<array{name: string, meter: Meter|null}> */
    private array $stack = [];

    /**
     * Create the integration that meters Artisan commands.
     */
    public function __construct(
        private readonly BudgieManager $budgie,
        private readonly Application $app,
        private readonly Config $config,
    ) {}

    /**
     * Listen for commands starting and finishing.
     */
    public function register(Dispatcher $events): void
    {
        $events->listen(CommandStarting::class, function (CommandStarting $event): void {
            $this->start((string) $event->command);
        });

        $events->listen(CommandFinished::class, function (CommandFinished $event): void {
            $this->finish((string) $event->command, $event->exitCode);
        });
    }

    /**
     * Start metering a command when it has a budget.
     */
    public function start(string $name): void
    {
        $meter = null;
        $class = $this->budgie->enabled() ? $this->classOf($name) : null;

        if ($this->budgie->enabled() && (! $this->isExcluded($name) || $this->budgie->resolver()->isDeclared($class, 'handle'))) {
            $budget = $this->budgie->resolver()->resolve(ScopeKind::Command, $class, $class === null ? null : 'handle');

            if ($budget !== null) {
                $meter = $this->budgie->start(ScopeKind::Command, $name, $budget, ['class' => $class]);
            }
        }

        // Always push, so starts and finishes stay paired for nested commands.
        $this->stack[] = ['name' => $name, 'meter' => $meter];
    }

    /**
     * Enforce the budget of the command that finished, or drop its meter if it failed.
     */
    public function finish(string $name, int $exitCode): void
    {
        $entry = array_pop($this->stack);

        if ($entry === null || $entry['meter'] === null) {
            return;
        }

        if ($exitCode !== 0) {
            $this->budgie->discard($entry['meter']);

            return;
        }

        $this->budgie->finish($entry['meter']);
    }

    /**
     * The class behind a command name, or null when it cannot be found.
     *
     * @return class-string|null
     */
    private function classOf(string $name): ?string
    {
        if ($name === '') {
            return null;
        }

        try {
            $command = $this->app->make(Kernel::class)->all()[$name] ?? null;
        } catch (Throwable) {
            return null;
        }

        return is_object($command) ? $command::class : null;
    }

    /**
     * Whether a command is unnamed or listed in budgie.except.commands.
     */
    private function isExcluded(string $name): bool
    {
        /** @var list<string> $patterns */
        $patterns = (array) $this->config->get('budgie.except.commands', []);

        return $name === '' || ($patterns !== [] && Str::is($patterns, $name));
    }
}
