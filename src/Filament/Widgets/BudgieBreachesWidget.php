<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Filament\Widgets;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;
use Usamamuneerchaudhary\Budgie\Filament\Widgets\Concerns\AuthorizesBreachAccess;
use Usamamuneerchaudhary\Budgie\Models\Breach;

class BudgieBreachesWidget extends TableWidget
{
    use AuthorizesBreachAccess;

    protected static ?int $sort = 91;

    protected int|string|array $columnSpan = 'full';

    /**
     * List the recorded breaches, newest first, filtered to this environment by default.
     */
    public function table(Table $table): Table
    {
        return $table
            ->heading('Budget breaches')
            ->query(Breach::query())
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('target')
                    ->label('Target')
                    ->searchable()
                    ->limit(60)
                    ->description(fn (Breach $record): ?string => $record->origin())
                    ->tooltip(fn (Breach $record): ?string => $record->most_repeated_query),
                TextColumn::make('kind')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ScopeKind::tryFrom($state)?->label() ?? $state),
                TextColumn::make('violations')
                    ->label('Over on')
                    ->state(fn (Breach $record): array => $record->violatedMetrics())
                    ->badge()
                    ->color('danger'),
                TextColumn::make('queries')->numeric()->sortable(),
                TextColumn::make('duplicates')->numeric()->sortable(),
                TextColumn::make('ms')->label('Time (ms)')->numeric(0)->sortable(),
                TextColumn::make('events')->label('Events (est.)')->numeric()->sortable()
                    ->tooltip('Estimated monitoring events: roughly what Nightwatch counts for this request or job'),
                TextColumn::make('logs')->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('exceptions')->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('http')->label('HTTP')->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('url')->limit(50)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('environment')->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('When')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('kind')->options(
                    collect(ScopeKind::cases())->mapWithKeys(fn (ScopeKind $kind): array => [$kind->value => $kind->label()])->all(),
                ),
                SelectFilter::make('environment')
                    ->options(fn (): array => Breach::query()
                        ->distinct()
                        ->orderBy('environment')
                        ->pluck('environment', 'environment')
                        ->put(app()->environment(), app()->environment())
                        ->all())
                    ->default(app()->environment()),
            ])
            ->emptyStateHeading('No breaches. Everything is within budget.');
    }
}
