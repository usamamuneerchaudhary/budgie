<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Usamamuneerchaudhary\Budgie\Filament\Widgets\Concerns\AuthorizesBreachAccess;
use Usamamuneerchaudhary\Budgie\Models\Breach;

class BudgieStatsWidget extends StatsOverviewWidget
{
    use AuthorizesBreachAccess;

    protected static ?int $sort = 90;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'Budgie';

    protected ?string $description = 'Performance budget breaches recorded in this environment.';

    /**
     * Breaches in the last day, targets over budget this week and the worst offender.
     */
    protected function getStats(): array
    {
        $last24h = $this->breaches()->where('created_at', '>=', now()->subDay())->count();
        $previous24h = $this->breaches()
            ->whereBetween('created_at', [now()->subDays(2), now()->subDay()])
            ->count();

        $weekly = $this->breaches()->where('created_at', '>=', now()->subWeek());

        $targetsOver = (clone $weekly)->distinct()->count('target');

        /** @var object{target: string, breaches: int}|null $worst */
        $worst = (clone $weekly)
            ->selectRaw('target, count(*) as breaches')
            ->groupBy('target')
            ->orderByDesc('breaches')
            ->toBase()
            ->first();

        $trend = $last24h - $previous24h;

        return [
            Stat::make('Breaches (24h)', number_format($last24h))
                ->description($trend === 0 ? 'Same as the day before' : sprintf('%+d vs the day before', $trend))
                ->color($last24h === 0 ? 'success' : ($trend > 0 ? 'danger' : 'warning')),

            Stat::make('Over budget (7 days)', number_format($targetsOver))
                ->description($targetsOver === 1 ? 'route, component or job' : 'routes, components or jobs')
                ->color($targetsOver === 0 ? 'success' : 'warning'),

            Stat::make('Worst offender (7 days)', $worst === null ? 'None' : trans_choice('{1} :count breach|[2,*] :count breaches', (int) $worst->breaches))
                ->description($worst === null ? 'Everything is within budget' : self::shorten((string) $worst->target))
                ->color($worst === null ? 'success' : 'danger'),
        ];
    }

    /**
     * A target short enough for a card: "GET /orders" for a route, the base
     * name for a class.
     */
    private static function shorten(string $target): string
    {
        $target = Str::contains($target, '\\') && ! Str::contains($target, ' ')
            ? class_basename($target)
            : Str::before($target, ' (');

        return Str::limit($target, 40);
    }

    /**
     * Breaches from this environment only, for databases that several share.
     *
     * @return Builder<Breach>
     */
    private function breaches(): Builder
    {
        return Breach::query()->where('environment', app()->environment());
    }
}
