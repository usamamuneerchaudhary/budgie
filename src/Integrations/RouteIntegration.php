<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Integrations;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Route;
use Illuminate\Routing\ViewController;
use Illuminate\Support\Str;
use Usamamuneerchaudhary\Budgie\Budget;
use Usamamuneerchaudhary\Budgie\BudgieManager;
use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;
use Usamamuneerchaudhary\Budgie\Meter;
use Usamamuneerchaudhary\Budgie\Support\SafeUrl;
use WeakMap;

/**
 * Meters every HTTP request whose route (or its controller) has a budget.
 * Budgets come from #[Budgie] on the controller, Route::...->budgie(...),
 * or the "routes" default in config.
 */
final class RouteIntegration
{
    /** @var WeakMap<Request, Meter> */
    private WeakMap $meters;

    /** @var WeakMap<Request, true> */
    private WeakMap $handling;

    /**
     * Create the integration that meters HTTP requests.
     */
    public function __construct(
        private readonly BudgieManager $budgie,
        private readonly Config $config,
    ) {
        $this->meters = new WeakMap;
        $this->handling = new WeakMap;
    }

    /**
     * Follow every request from start to finish, so breaches inside it surface
     * once it has been handled. Routes themselves are only metered when asked.
     */
    public function register(Dispatcher $events, bool $meterRoutes = true): void
    {
        $events->listen(RouteMatched::class, function (RouteMatched $event) use ($meterRoutes): void {
            if (! isset($this->handling[$event->request])) {
                $this->handling[$event->request] = true;
                $this->budgie->beginRequest();
            }

            if ($meterRoutes) {
                $this->start($event->route, $event->request);
            }
        });

        $events->listen(RequestHandled::class, function (RequestHandled $event): void {
            $this->finish($event->request);

            if (isset($this->handling[$event->request])) {
                unset($this->handling[$event->request]);
                $this->budgie->endRequest();
            }
        });
    }

    /**
     * Start metering a request when its route has a budget.
     */
    public function start(Route $route, Request $request): void
    {
        if (! $this->budgie->enabled() || isset($this->meters[$request])) {
            return;
        }

        $budget = self::budgetFor($route, $this->budgie, $this->config);

        if ($budget === null) {
            return;
        }

        $meter = $this->budgie->start(ScopeKind::Route, self::describe($route), $budget, [
            'url' => SafeUrl::fromRequest($request),
            'method' => $request->getMethod(),
            'route' => $route->getName(),
        ]);

        if ($meter !== null) {
            $this->meters[$request] = $meter;
        }
    }

    /**
     * Stop metering a request and enforce the budget of its route.
     */
    public function finish(Request $request): void
    {
        // Livewire meters live for one request at most; drop any left behind by an exception.
        $this->budgie->flush(ScopeKind::Livewire);
        $this->budgie->flush(ScopeKind::LivewireAction);

        $meter = $this->meters[$request] ?? null;

        if ($meter === null) {
            return;
        }

        unset($this->meters[$request]);

        $this->budgie->finish($meter);
    }

    /**
     * The effective budget for a route, or null when nothing applies.
     */
    public static function budgetFor(Route $route, BudgieManager $budgie, Config $config): ?Budget
    {
        $explicit = self::explicitBudget($route);
        [$class, $method] = self::controllerOf($route);

        // Full-page Livewire components are metered by the Livewire integration.
        if ($class !== null && self::isLivewireComponent($class)) {
            return $explicit;
        }

        if ($explicit === null && ! $budgie->resolver()->isDeclared($class, $method)
            && (self::isExcluded($route, $config) || self::isVendorRoute($route))) {
            return null;
        }

        return $budgie->resolver()->resolve(ScopeKind::Route, $class, $method, $explicit);
    }

    /**
     * The budget set with Route::...->budgie(). An empty ->budgie() means
     * "guard this route with its baseline".
     */
    public static function explicitBudget(Route $route): ?Budget
    {
        $action = $route->getAction();

        if (! array_key_exists('budgie', $action) || ! is_array($action['budgie'])) {
            return null;
        }

        return Budget::fromArray($action['budgie']) ?? new Budget;
    }

    /**
     * The controller class and method behind a route, or nulls for a closure.
     *
     * @return array{0: class-string|null, 1: string|null}
     */
    public static function controllerOf(Route $route): array
    {
        $uses = $route->getAction('uses');

        if (! is_string($uses)) {
            return [null, null];
        }

        $class = Str::before($uses, '@');
        $method = Str::contains($uses, '@') ? Str::after($uses, '@') : '__invoke';

        if (! class_exists($class)) {
            return [null, null];
        }

        /** @var class-string $class */
        return [$class, $method];
    }

    /**
     * The name budgets and baselines are keyed by, e.g. "GET /orders (OrderController@index)".
     */
    public static function describe(Route $route): string
    {
        $verb = collect($route->methods())->reject(static fn (string $verb): bool => $verb === 'HEAD')->implode('|');
        [$class, $method] = self::controllerOf($route);
        $action = $class === null ? 'Closure' : class_basename($class).($method === '__invoke' ? '' : "@{$method}");

        return sprintf('%s /%s (%s)', $verb, ltrim($route->uri(), '/'), $action);
    }

    /**
     * Whether a class is a Livewire component.
     */
    public static function isLivewireComponent(string $class): bool
    {
        return class_exists('Livewire\\Component') && is_subclass_of($class, 'Livewire\\Component');
    }

    /**
     * Routes registered by packages (Laravel's own storage route, Telescope, Horizon...).
     * Route::view() points at a controller inside Laravel, but the page is the app's own.
     */
    public static function isVendorRoute(Route $route): bool
    {
        $uses = $route->getAction('uses');

        if (is_string($uses) && is_a(ltrim(Str::before($uses, '@'), '\\'), ViewController::class, true)) {
            return false;
        }

        try {
            if ($uses instanceof \Closure) {
                $file = (new \ReflectionFunction($uses))->getFileName();
            } else {
                [$class] = self::controllerOf($route);
                $file = $class === null ? false : (new \ReflectionClass($class))->getFileName();
            }
        } catch (\ReflectionException) {
            return false;
        }

        return is_string($file) && Str::contains($file, DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR);
    }

    /**
     * Whether the URI or name of a route is listed in budgie.except.routes.
     */
    public static function isExcluded(Route $route, Config $config): bool
    {
        /** @var list<string> $patterns */
        $patterns = (array) $config->get('budgie.except.routes', []);

        if ($patterns === []) {
            return false;
        }

        $uri = ltrim($route->uri(), '/');
        $name = (string) $route->getName();

        return Str::is($patterns, $uri) || ($name !== '' && Str::is($patterns, $name));
    }
}
