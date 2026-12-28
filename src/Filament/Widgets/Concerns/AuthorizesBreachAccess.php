<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Filament\Widgets\Concerns;

use Usamamuneerchaudhary\Budgie\Filament\FilamentDefaults;

/**
 * Applies BudgiePlugin::authorize() to a widget: hidden when it renders, and
 * refused when it is called directly.
 */
trait AuthorizesBreachAccess
{
    /**
     * Whether the current user may see breaches. Without the plugin on the
     * panel there is no rule to apply, so the widget is visible.
     */
    public static function canView(): bool
    {
        return FilamentDefaults::plugin()?->isAuthorized() ?? true;
    }

    /**
     * Livewire runs this on every request, so later calls are checked too.
     */
    public function bootAuthorizesBreachAccess(): void
    {
        abort_unless(static::canView(), 403);
    }
}
