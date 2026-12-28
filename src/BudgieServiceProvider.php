<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie;

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Cache\Events\KeyForgetFailed;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Cache\Events\KeyWriteFailed;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Routing\Route;
use Livewire\EventBus;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Throwable;
use Usamamuneerchaudhary\Budgie\Baseline\Baseline;
use Usamamuneerchaudhary\Budgie\Commands\CoverageCommand;
use Usamamuneerchaudhary\Budgie\Filament\FilamentDefaults;
use Usamamuneerchaudhary\Budgie\Integrations\ConsoleIntegration;
use Usamamuneerchaudhary\Budgie\Integrations\LivewireIntegration;
use Usamamuneerchaudhary\Budgie\Integrations\QueueIntegration;
use Usamamuneerchaudhary\Budgie\Integrations\RouteIntegration;

class BudgieServiceProvider extends PackageServiceProvider
{
    /**
     * Register the config file, migration and coverage command.
     */
    public function configurePackage(Package $package): void
    {
        $package
            ->name('budgie')
            ->hasConfigFile()
            ->hasMigration('create_budgie_breaches_table')
            ->hasCommand(CoverageCommand::class);
    }

    /**
     * Bind the shared services as singletons.
     */
    public function packageRegistered(): void
    {
        $this->app->singleton(BudgetResolver::class);
        $this->app->singleton(Baseline::class);
        $this->app->singleton(BudgieManager::class);
        $this->app->singleton(RouteIntegration::class);
        $this->app->singleton(QueueIntegration::class);
        $this->app->singleton(ConsoleIntegration::class);
        $this->app->singleton(LivewireIntegration::class);
    }

    /**
     * Wire up what is counted and where budgets apply. This also happens when
     * budgie.enabled is false: scopes check it as they start, so measure() and
     * assertWithin() keep counting and enable() works at any time.
     */
    public function packageBooted(): void
    {
        $this->registerRouteMacro();

        /** @var Dispatcher $events */
        $events = $this->app->make(Dispatcher::class);
        $budgie = $this->app->make(BudgieManager::class);

        $events->listen(QueryExecuted::class, static function (QueryExecuted $event) use ($budgie): void {
            $budgie->recordQuery($event);
        });

        if (config('budgie.watch.http', true)) {
            $events->listen(RequestSending::class, static function () use ($budgie): void {
                $budgie->recordHttp();
            });
        }

        if (config('budgie.watch.logs', true)) {
            $events->listen(MessageLogged::class, static function () use ($budgie): void {
                $budgie->record('logs');
            });
        }

        if (config('budgie.watch.exceptions', true)) {
            // Counted where Laravel reports them, after dontReport and throttling,
            // so this is what actually reaches Sentry, Nightwatch or Flare.
            $this->callAfterResolving(ExceptionHandler::class, static function (ExceptionHandler $handler) use ($budgie): void {
                if (method_exists($handler, 'reportable')) {
                    $handler->reportable(static function (Throwable $exception) use ($budgie): void {
                        $budgie->record('exceptions', $exception);
                    });
                }
            });
        }

        if (config('budgie.watch.events', true)) {
            $this->listenForActivity($events, $budgie);
        }

        $this->app->make(RouteIntegration::class)->register($events, (bool) config('budgie.watch.routes', true));

        if (config('budgie.watch.jobs', true)) {
            $this->app->make(QueueIntegration::class)->register($events);
        }

        if (config('budgie.watch.commands', true)) {
            $this->app->make(ConsoleIntegration::class)->register($events);
        }

        if (config('budgie.watch.livewire', true) && LivewireIntegration::available()) {
            $this->app->make(LivewireIntegration::class)->register($this->app->make(EventBus::class));
        }

        if (FilamentDefaults::available()) {
            $budgie->resolver()->registerDefault(FilamentDefaults::resolve(...));
        }
    }

    /**
     * The rest of what monitoring services record as separate events. Only the
     * `events` estimate uses these.
     */
    private function listenForActivity(Dispatcher $events, BudgieManager $budgie): void
    {
        $activities = [
            'cache' => [CacheHit::class, CacheMissed::class, KeyWritten::class, KeyForgotten::class, KeyWriteFailed::class, KeyForgetFailed::class],
            'mail' => [MessageSent::class],
            'notifications' => [NotificationSent::class],
            'jobs' => [JobQueued::class],
        ];

        foreach ($activities as $activity => $eventClasses) {
            $eventClasses = array_values(array_filter($eventClasses, 'class_exists'));

            if ($eventClasses !== []) {
                $events->listen($eventClasses, static function () use ($budgie, $activity): void {
                    $budgie->record($activity);
                });
            }
        }
    }

    /**
     * Add the Route::...->budgie() macro.
     */
    private function registerRouteMacro(): void
    {
        if (Route::hasMacro('budgie')) {
            return;
        }

        /*
         * Route::get('/orders', ListOrders::class)->budgie(queries: 8, duplicates: 0);
         */
        Route::macro('budgie', function (
            ?int $queries = null,
            ?int $duplicates = null,
            ?int $ms = null,
            ?int $http = null,
            ?int $logs = null,
            ?int $exceptions = null,
            ?int $events = null,
        ): Route {
            /** @var Route $this */
            $this->action['budgie'] = Budget::make($queries, $duplicates, $ms, $http, $logs, $exceptions, $events)->toArray();

            return $this;
        });
    }
}
