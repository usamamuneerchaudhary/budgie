<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpToken;
use ReflectionClass;
use Symfony\Component\Finder\SplFileInfo;
use Throwable;
use Usamamuneerchaudhary\Budgie\Budget;
use Usamamuneerchaudhary\Budgie\BudgieManager;
use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;
use Usamamuneerchaudhary\Budgie\Exceptions\InvalidBaselineException;
use Usamamuneerchaudhary\Budgie\Integrations\RouteIntegration;

/**
 * Lists the routes, Livewire components, jobs and commands in your app,
 * their budget and recorded baseline. Use --min in CI to keep coverage up.
 *
 * An entry is covered when something is actually enforced on it: a fixed
 * limit, or a recorded baseline. A bare #[Budgie] with no baseline recorded
 * yet enforces nothing, so it does not count until you record one.
 *
 * @phpstan-type Row array{kind: string, target: string, limits: string, baseline: string|null, source: string|null, covered: bool}
 */
class CoverageCommand extends Command
{
    protected $signature = 'budgie:coverage
        {--uncovered : Only list entries without an enforced budget}
        {--strict : Only count budgets declared on the code itself, not config or panel defaults}
        {--min= : Exit with an error when coverage is below this percentage}
        {--json : Output the report as JSON}';

    protected $description = 'Show which routes, Livewire components, jobs and commands have a performance budget';

    /** @var array<string, string> file => why its class could not be loaded */
    private array $skipped = [];

    /**
     * Print the report. Fails when the baseline file is not valid, or when
     * coverage is below --min.
     */
    public function handle(BudgieManager $budgie, Router $router): int
    {
        $strict = (bool) $this->option('strict');

        try {
            $budgie->baseline()->targets();
        } catch (InvalidBaselineException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $routes = $this->routeRows($budgie, $router);
        $listed = array_column($routes, 'class');

        // A full-page component is already listed under its route.
        $rows = collect($routes)
            ->map(function (array $row): array {
                unset($row['class']);

                return $row;
            })
            ->concat($this->classRows($budgie, array_filter($listed)))
            ->map(fn (array $row): array => ['covered' => $row['covered'] && (! $strict || $row['source'] === 'attribute')] + $row)
            ->values();

        $covered = $rows->where('covered', true)->count();
        $total = $rows->count();
        $percentage = $total === 0 ? 100.0 : round($covered / $total * 100, 1);

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'total' => $total,
                'covered' => $covered,
                'percentage' => $percentage,
                'entries' => $rows->all(),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->renderTable($rows->all());
            $this->newLine();
            $this->line(sprintf(
                '<options=bold>Budget coverage: %s%% (%d of %d)%s</>',
                $percentage,
                $covered,
                $total,
                $strict ? ', counting budgets declared on the code only' : '',
            ));

            foreach ($this->skipped as $file => $reason) {
                $this->line("<fg=yellow>Skipped {$file}: {$reason}</>");
            }

            if ($rows->contains(fn (array $row): bool => $row['source'] !== null && ! $row['covered'] && $row['baseline'] === null && $row['limits'] === '-')) {
                $this->line('<fg=yellow>Some budgets have no baseline yet. Record one with: BUDGIE_RECORD=true vendor/bin/pest</>');
            }
        }

        $minimum = $this->option('min');

        if ($minimum !== null && $percentage < (float) $minimum) {
            if ($this->option('json')) {
                return self::FAILURE;
            }

            $this->components->error(sprintf('Budget coverage %s%% is below the required %s%%.', $percentage, $minimum));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * One row per route. `class` is set when the row stands for a Livewire
     * component, so that the component is not listed a second time.
     *
     * @return list<array{kind: string, target: string, limits: string, baseline: string|null, source: string|null, covered: bool, class: string|null}>
     */
    private function routeRows(BudgieManager $budgie, Router $router): array
    {
        $rows = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            $explicit = RouteIntegration::explicitBudget($route);

            if ($explicit === null && $this->isFrameworkRoute($route)) {
                continue;
            }

            [$class, $method] = RouteIntegration::controllerOf($route);
            $isLivewire = $class !== null && RouteIntegration::isLivewireComponent($class);
            $target = RouteIntegration::describe($route);

            // A full-page Livewire route is metered as the component (unless the route has its own budget).
            if ($isLivewire && $explicit === null) {
                $budget = $budgie->resolver()->resolve(ScopeKind::Livewire, $class);
                $target = $class;
                $declared = $budgie->resolver()->isDeclared($class);
            } else {
                $budget = RouteIntegration::budgetFor($route, $budgie, $this->laravel['config']);
                $declared = $budgie->resolver()->isDeclared($class, $isLivewire ? null : $method, $explicit);
            }

            $rows[] = $this->row($budgie, $isLivewire ? 'route (livewire)' : 'route', RouteIntegration::describe($route), $target, $budget, $declared)
                + ['class' => $isLivewire && $explicit === null ? $class : null];
        }

        return $rows;
    }

    /**
     * One row per Livewire component, job and command found in the scanned
     * paths, leaving out the classes a route already stands for.
     *
     * @param  array<int, string>  $listed
     * @return list<Row>
     */
    private function classRows(BudgieManager $budgie, array $listed): array
    {
        $rows = [];
        $commandNames = $this->commandNames();

        foreach (array_diff($this->discoverClasses(), $listed) as $class) {
            $kind = match (true) {
                class_exists('Livewire\\Component') && is_subclass_of($class, 'Livewire\\Component') => ScopeKind::Livewire,
                is_subclass_of($class, ShouldQueue::class) => ScopeKind::Job,
                is_subclass_of($class, Command::class) => ScopeKind::Command,
                default => null,
            };

            if ($kind === null) {
                continue;
            }

            $method = $kind === ScopeKind::Livewire ? null : 'handle';
            $budget = $budgie->resolver()->resolve($kind, $class, $method);

            // Commands are metered (and baselined) under their command name.
            $target = $kind === ScopeKind::Command ? ($commandNames[$class] ?? $class) : $class;

            $rows[] = $this->row($budgie, strtolower($kind->label()), $target === $class ? $class : "{$target} ({$class})", $target, $budget, $budgie->resolver()->isDeclared($class, $method));
        }

        return $rows;
    }

    /**
     * Build one table row, and work out whether anything is enforced on it.
     *
     * @return Row
     */
    private function row(BudgieManager $budgie, string $kind, string $label, string $target, ?Budget $budget, bool $declared): array
    {
        $recorded = $budget === null ? null : $budgie->baseline()->for($target);

        return [
            'kind' => $kind,
            'target' => $label,
            'limits' => $budget === null || $budget->isEmpty() ? '-' : $budget->describe(),
            'baseline' => $recorded === null ? null : collect($recorded)->map(fn (int $value, string $metric): string => "{$metric} {$value}")->implode(', '),
            'source' => $budget === null ? null : ($declared ? 'attribute' : 'default'),
            'covered' => $budget !== null && (! $budget->isEmpty() || $recorded !== null),
        ];
    }

    /**
     * The registered command name for each command class.
     *
     * @return array<class-string, string>
     */
    private function commandNames(): array
    {
        try {
            $commands = $this->laravel->make(Kernel::class)->all();
        } catch (Throwable) {
            return [];
        }

        $names = [];

        foreach ($commands as $name => $command) {
            $names[$command::class] ??= (string) $name;
        }

        return $names;
    }

    /**
     * Find the concrete classes in the scanned paths. A class that cannot be
     * loaded, for example because its parent is an optional package that is not
     * installed, is skipped and reported.
     *
     * @return list<class-string>
     */
    private function discoverClasses(): array
    {
        $classes = [];

        /** @var list<string> $paths */
        $paths = (array) config('budgie.coverage.paths', ['app']);

        foreach ($paths as $path) {
            $directory = Str::startsWith($path, DIRECTORY_SEPARATOR) ? $path : base_path($path);

            if (! is_dir($directory)) {
                continue;
            }

            /** @var SplFileInfo $file */
            foreach (File::allFiles($directory) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $class = $this->classInFile($file->getContents());

                try {
                    if ($class !== null && class_exists($class) && ! (new ReflectionClass($class))->isAbstract()) {
                        $classes[] = $class;
                    }
                } catch (Throwable $exception) {
                    $this->skipped[$file->getRelativePathname()] = $exception->getMessage();
                }
            }
        }

        sort($classes);

        return array_values(array_unique($classes));
    }

    /**
     * The first named class in a file. Returns null for files without a
     * namespace or a class, such as config files and enums.
     *
     * @return class-string|null
     */
    private function classInFile(string $contents): ?string
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($contents),
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));
        $namespace = null;

        foreach ($tokens as $index => $token) {
            $next = $tokens[$index + 1] ?? null;

            if ($token->is(T_NAMESPACE)) {
                $namespace ??= $next?->text;
            }

            if ($token->is(T_CLASS) && $next?->is(T_STRING) && $namespace !== null) {
                /** @var class-string */
                return $namespace.'\\'.$next->text;
            }
        }

        return null;
    }

    /**
     * Whether to leave a route out because it is excluded or comes from a package.
     */
    private function isFrameworkRoute(Route $route): bool
    {
        return RouteIntegration::isExcluded($route, $this->laravel['config']) || RouteIntegration::isVendorRoute($route);
    }

    /**
     * Print the rows as a table, or only the uncovered ones with --uncovered.
     *
     * @param  list<Row>  $rows
     */
    private function renderTable(array $rows): void
    {
        if ($this->option('uncovered')) {
            $rows = array_filter($rows, static fn (array $row): bool => ! $row['covered']);
        }

        $rows = collect($rows)->map(fn (array $row): array => [
            $row['kind'],
            $row['target'],
            $row['limits'],
            $row['baseline'] ?? ($row['source'] === null ? '-' : '<fg=yellow>not recorded</>'),
            match (true) {
                $row['source'] === null => '<fg=red>none</>',
                ! $row['covered'] => '<fg=yellow>'.$row['source'].', nothing enforced yet</>',
                default => '<fg=green>'.$row['source'].'</>',
            },
        ]);

        if ($rows->isEmpty()) {
            $this->components->info('Nothing to show.');

            return;
        }

        $this->table(['Kind', 'Target', 'Limits', 'Baseline', 'Source'], $rows->all());
    }
}
