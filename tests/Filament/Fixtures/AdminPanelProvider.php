<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Filament\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Usamamuneerchaudhary\Budgie\Filament\BudgiePlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->pages([PostsPage::class, GenerousPostsPage::class])
            ->middleware([EncryptCookies::class, StartSession::class, ShareErrorsFromSession::class])
            ->plugins([
                BudgiePlugin::make()
                    ->pageBudget(queries: 2)
                    ->widgetBudget(queries: 25),
            ]);
    }
}
