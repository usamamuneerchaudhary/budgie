<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Livewire\Livewire;
use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;
use Usamamuneerchaudhary\Budgie\Exceptions\BudgetExceededException;
use Usamamuneerchaudhary\Budgie\Filament\BudgiePlugin;
use Usamamuneerchaudhary\Budgie\Filament\Widgets\BudgieBreachesWidget;
use Usamamuneerchaudhary\Budgie\Filament\Widgets\BudgieStatsWidget;
use Usamamuneerchaudhary\Budgie\Models\Breach;
use Usamamuneerchaudhary\Budgie\Tests\Filament\FilamentTestCase;
use Usamamuneerchaudhary\Budgie\Tests\Filament\Fixtures\GenerousPostsPage;
use Usamamuneerchaudhary\Budgie\Tests\Filament\Fixtures\PostsPage;

uses(FilamentTestCase::class);

beforeEach(function () {
    $this->seedPosts(5);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('applies the panel page budget to Filament pages', function () {
    Livewire::test(PostsPage::class);
})->throws(BudgetExceededException::class, 'Livewire component ['.PostsPage::class.'] went over budget');

it('lets a page attribute override the panel page budget', function () {
    Livewire::test(GenerousPostsPage::class)->assertSee('5 posts');
});

it('enforces the panel page budget on real panel requests', function () {
    $this->get('/admin/posts-page');
})->throws(BudgetExceededException::class, PostsPage::class);

it('exposes the plugin configuration', function () {
    $plugin = BudgiePlugin::get();

    expect($plugin->getPageBudget()?->toArray())->toBe(['queries' => 2])
        ->and($plugin->getWidgetBudget()?->toArray())->toBe(['queries' => 25])
        ->and(Filament::getPanel('admin')->getWidgets())
        ->toContain(BudgieStatsWidget::class, BudgieBreachesWidget::class);
});

it('renders recorded breaches in the widgets', function () {
    Breach::query()->create([
        'kind' => ScopeKind::Route->value,
        'target' => 'GET /orders (OrderController@index)',
        'budget' => ['queries' => 8],
        'violations' => [['metric' => 'queries', 'limit' => 8, 'actual' => 14, 'detail' => null]],
        'queries' => 14,
        'duplicates' => 6,
        'ms' => 120.5,
        'http' => 0,
        'environment' => 'testing',
        'created_at' => now(),
    ]);

    Livewire::test(BudgieBreachesWidget::class)
        ->assertSee('GET /orders (OrderController@index)')
        ->assertSee('queries');

    Livewire::test(BudgieStatsWidget::class)
        ->assertSee('Breaches (24h)')
        ->assertSee('Worst offender (7 days)')
        ->assertSee('1 breach')
        ->assertSee('GET /orders');
});

it('shows an empty state when nothing went over budget', function () {
    Livewire::test(BudgieBreachesWidget::class)->assertSee('Everything is within budget');
});

it('applies the page budget when a test does not set the current panel', function () {
    Filament::setCurrentPanel(null);

    Livewire::test(PostsPage::class);
})->throws(BudgetExceededException::class, PostsPage::class);

it('shows the widgets to everyone by default', function () {
    expect(BudgieStatsWidget::canView())->toBeTrue()
        ->and(BudgieBreachesWidget::canView())->toBeTrue();
});

it('hides and refuses the widgets when the user is not authorized', function (string $widget) {
    BudgiePlugin::get()->authorize(fn (): bool => false);

    expect($widget::canView())->toBeFalse();

    Livewire::test($widget)->assertForbidden();
})->with([[BudgieStatsWidget::class], [BudgieBreachesWidget::class]]);

it('only shows breaches from the current environment', function () {
    Breach::query()->create([
        'kind' => ScopeKind::Route->value,
        'target' => 'GET /staging-only (OrderController@index)',
        'budget' => ['queries' => 8],
        'violations' => [['metric' => 'queries', 'limit' => 8, 'actual' => 14, 'detail' => null]],
        'environment' => 'staging',
        'created_at' => now(),
    ]);

    Livewire::test(BudgieBreachesWidget::class)->assertDontSee('staging-only');
    Livewire::test(BudgieStatsWidget::class)->assertDontSee('staging-only');

    Livewire::test(BudgieBreachesWidget::class)
        ->filterTable('environment', 'staging')
        ->assertSee('staging-only');
});
