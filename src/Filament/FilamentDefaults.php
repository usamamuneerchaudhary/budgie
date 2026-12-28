<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Filament;

use Filament\Facades\Filament;
use Filament\Pages\BasePage;
use Filament\Widgets\Widget;
use Throwable;
use Usamamuneerchaudhary\Budgie\Budget;
use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;

/**
 * Supplies the page and widget budgets configured on BudgiePlugin for the
 * panel that is currently being served, or the default panel when none is
 * (Livewire::test() on a page does not set one).
 */
final class FilamentDefaults
{
    /**
     * Whether Filament is installed.
     */
    public static function available(): bool
    {
        return class_exists(Filament::class) && class_exists(BasePage::class);
    }

    /**
     * The default budget for a Filament page or widget, or null for any other class.
     *
     * @param  class-string  $class
     */
    public static function resolve(string $class, ScopeKind $kind): ?Budget
    {
        if ($kind !== ScopeKind::Livewire) {
            return null;
        }

        $isPage = is_subclass_of($class, BasePage::class);
        $isWidget = ! $isPage && class_exists(Widget::class) && is_subclass_of($class, Widget::class);

        if (! $isPage && ! $isWidget) {
            return null;
        }

        $plugin = self::plugin();

        if ($plugin === null) {
            return null;
        }

        return $isPage ? $plugin->getPageBudget() : $plugin->getWidgetBudget();
    }

    /**
     * The plugin registered on the current panel, if any.
     */
    public static function plugin(): ?BudgiePlugin
    {
        try {
            $panel = Filament::getCurrentOrDefaultPanel();

            if ($panel === null || ! $panel->hasPlugin('budgie')) {
                return null;
            }

            $plugin = $panel->getPlugin('budgie');
        } catch (Throwable) {
            return null;
        }

        return $plugin instanceof BudgiePlugin ? $plugin : null;
    }
}
