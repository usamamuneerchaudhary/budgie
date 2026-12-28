<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Filament;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;
use Usamamuneerchaudhary\Budgie\Budget;
use Usamamuneerchaudhary\Budgie\Filament\Widgets\BudgieBreachesWidget;
use Usamamuneerchaudhary\Budgie\Filament\Widgets\BudgieStatsWidget;

/**
 * ->plugins([
 *     BudgiePlugin::make()
 *         ->pageBudget(duplicates: 0)   // every page: no N+1, and no worse than its baseline
 *         ->widgetBudget(),             // every widget: no worse than its baseline
 * ])
 */
final class BudgiePlugin implements Plugin
{
    use EvaluatesClosures;

    private bool|Closure $authorized = true;

    private ?Budget $pageBudget = null;

    private ?Budget $widgetBudget = null;

    private bool $dashboardWidgets = true;

    /**
     * Create the plugin, ready to configure on a panel.
     */
    public static function make(): static
    {
        return app(self::class);
    }

    /**
     * The plugin as configured on the current panel.
     */
    public static function get(): static
    {
        /** @var static */
        return filament(app(self::class)->getId());
    }

    /**
     * The id the plugin is registered under.
     */
    public function getId(): string
    {
        return 'budgie';
    }

    /**
     * A default budget for every Filament page in this panel (resource pages,
     * custom pages, the dashboard). #[Budgie] on a page class is layered on top.
     * Called with no limits, every page is guarded by its recorded baseline.
     */
    public function pageBudget(?int $queries = null, ?int $duplicates = null, ?int $ms = null, ?int $http = null, ?int $logs = null, ?int $exceptions = null, ?int $events = null): static
    {
        $this->pageBudget = Budget::fromArray(compact('queries', 'duplicates', 'ms', 'http', 'logs', 'exceptions', 'events')) ?? new Budget;

        return $this;
    }

    /**
     * A default budget for every Filament widget rendered in this panel.
     */
    public function widgetBudget(?int $queries = null, ?int $duplicates = null, ?int $ms = null, ?int $http = null, ?int $logs = null, ?int $exceptions = null, ?int $events = null): static
    {
        $this->widgetBudget = Budget::fromArray(compact('queries', 'duplicates', 'ms', 'http', 'logs', 'exceptions', 'events')) ?? new Budget;

        return $this;
    }

    /**
     * Add the Budgie stats and breaches widgets to this panel's dashboard.
     * They read from the budgie_breaches table (budgie.store.enabled).
     */
    public function dashboardWidgets(bool $condition = true): static
    {
        $this->dashboardWidgets = $condition;

        return $this;
    }

    /**
     * Decide who may see the Budgie widgets. They list targets and URLs from
     * every user of the app, so limit them on panels that customers can open.
     *
     *     ->authorize(fn (): bool => auth()->user()?->is_admin ?? false)
     */
    public function authorize(bool|Closure $condition = true): static
    {
        $this->authorized = $condition;

        return $this;
    }

    /**
     * Whether the current user may see the Budgie widgets.
     */
    public function isAuthorized(): bool
    {
        return (bool) $this->evaluate($this->authorized);
    }

    /**
     * The default budget for pages, or null when none is set.
     */
    public function getPageBudget(): ?Budget
    {
        return $this->pageBudget;
    }

    /**
     * The default budget for widgets, or null when none is set.
     */
    public function getWidgetBudget(): ?Budget
    {
        return $this->widgetBudget;
    }

    /**
     * Whether the Budgie widgets are switched on for this panel.
     */
    public function hasDashboardWidgets(): bool
    {
        return $this->dashboardWidgets;
    }

    /**
     * Add the widgets to the panel when they are switched on and breaches are stored.
     */
    public function register(Panel $panel): void
    {
        if ($this->dashboardWidgets && config('budgie.store.enabled', false)) {
            $panel->widgets([
                BudgieStatsWidget::class,
                BudgieBreachesWidget::class,
            ]);
        }
    }

    /**
     * Nothing to boot. Required by the Filament plugin contract.
     */
    public function boot(Panel $panel): void {}
}
