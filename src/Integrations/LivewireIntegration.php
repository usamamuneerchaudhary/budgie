<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Integrations;

use Livewire\Component;
use Livewire\EventBus;
use Usamamuneerchaudhary\Budgie\BudgieManager;
use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;
use Usamamuneerchaudhary\Budgie\Meter;
use Usamamuneerchaudhary\Budgie\Support\Origin;
use Usamamuneerchaudhary\Budgie\Support\SafeUrl;
use WeakMap;

/**
 * Meters Livewire components (Filament pages and widgets included).
 *
 * - #[Budgie] on the component class: one budget per component per request,
 *   from mount/hydrate to dehydrate. Covers the initial render and every
 *   later roundtrip (wire:click, wire:model.live, polling...).
 * - #[Budgie] on a public action method: a budget for that single call.
 */
final class LivewireIntegration
{
    /** @var WeakMap<Component, Meter> */
    private WeakMap $meters;

    /**
     * Create the integration that meters Livewire components and actions.
     */
    public function __construct(private readonly BudgieManager $budgie)
    {
        $this->meters = new WeakMap;
    }

    /**
     * Whether Livewire is installed.
     */
    public static function available(): bool
    {
        return class_exists(EventBus::class) && class_exists(Component::class);
    }

    /**
     * Hook into Livewire's component lifecycle and action calls.
     */
    public function register(EventBus $bus): void
    {
        // "before" so the meter is running before mount()/hydrate()/the action execute;
        // "after" so dehydrate hooks are included. Same API on Livewire 3 and 4.
        $bus->before('mount', function (mixed $component): void {
            $this->startComponent($component);
        });

        $bus->before('hydrate', function (mixed $component): void {
            $this->startComponent($component);
        });

        $bus->after('dehydrate', function (mixed $component): void {
            $this->finishComponent($component);
        });

        $bus->before('call', function (mixed $component, mixed $method): ?callable {
            return $this->startAction($component, $method);
        });
    }

    /**
     * Start metering a component when it has a budget.
     */
    public function startComponent(mixed $component): void
    {
        if (! $this->budgie->enabled() || ! $component instanceof Component || isset($this->meters[$component])) {
            return;
        }

        $budget = $this->budgie->resolver()->resolve(ScopeKind::Livewire, $component::class);

        if ($budget === null) {
            return;
        }

        $meter = $this->budgie->start(ScopeKind::Livewire, self::describe($component), $budget, self::context($component));

        if ($meter !== null) {
            $this->meters[$component] = $meter;
        }
    }

    /**
     * Stop metering a component and enforce its budget.
     */
    public function finishComponent(mixed $component): void
    {
        if (! $component instanceof Component) {
            return;
        }

        $meter = $this->meters[$component] ?? null;

        if ($meter !== null) {
            unset($this->meters[$component]);
            $this->budgie->finish($meter);
        }
    }

    /**
     * Start metering an action. Returns the callback that enforces its budget once it has run.
     */
    public function startAction(mixed $component, mixed $method): ?callable
    {
        if (! $this->budgie->enabled() || ! $component instanceof Component || ! is_string($method) || str_starts_with($method, '__')) {
            return null;
        }

        $budget = $this->budgie->resolver()->resolve(ScopeKind::LivewireAction, $component::class, $method);

        if ($budget === null) {
            return null;
        }

        $meter = $this->budgie->start(
            ScopeKind::LivewireAction,
            class_basename(self::describe($component)).'::'.$method.'()',
            $budget,
            self::context($component) + ['method' => $method],
        );

        if ($meter === null) {
            return null;
        }

        return function (mixed $return = null) use ($meter): mixed {
            if (! $meter->isStopped()) {
                $this->budgie->finish($meter);
            }

            return $return;
        };
    }

    /**
     * The name budgets and baselines are keyed by. Single-file and other
     * anonymous components have a class name that contains a file path, which
     * differs per machine, so those go by their Livewire name.
     */
    private static function describe(Component $component): string
    {
        if (! str_contains($component::class, '@anonymous')) {
            return $component::class;
        }

        Origin::rememberComponent($component::class, $component->getName());

        return $component->getName();
    }

    /**
     * The component name and page URL to store with a breach. An update is sent
     * to Livewire's own endpoint, so its page is the referer. On the first
     * render the referer is the page before this one.
     *
     * @return array<string, mixed>
     */
    private static function context(Component $component): array
    {
        $request = request();
        $referer = $request->hasHeader('X-Livewire') ? $request->headers->get('referer') : null;

        return [
            'component' => $component->getName(),
            'url' => $referer === null ? SafeUrl::fromRequest($request) : SafeUrl::of($referer),
        ];
    }
}
