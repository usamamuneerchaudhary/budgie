<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Facades;

use Illuminate\Support\Facades\Facade;
use Usamamuneerchaudhary\Budgie\BudgieManager;

/**
 * @method static \Usamamuneerchaudhary\Budgie\Report measure(callable $callback, ?\Usamamuneerchaudhary\Budgie\Budget $budget = null, string $target = 'measured block')
 * @method static \Usamamuneerchaudhary\Budgie\Report assertWithin(callable $callback, ?int $queries = null, ?int $duplicates = null, ?int $ms = null, ?int $http = null, ?int $logs = null, ?int $exceptions = null, ?int $events = null, string $target = 'measured block')
 * @method static array<int, \Usamamuneerchaudhary\Budgie\Report> assertScales(callable $seed, callable $run, list<int> $sizes = [5, 25], int $tolerance = 0, ?string $connection = null, string $target = 'scaling check')
 * @method static mixed withoutBudgets(callable $callback)
 * @method static bool enabled()
 * @method static void enable()
 * @method static void disable()
 * @method static list<\Usamamuneerchaudhary\Budgie\Meter> activeMeters()
 * @method static \Usamamuneerchaudhary\Budgie\BudgetResolver resolver()
 * @method static \Usamamuneerchaudhary\Budgie\Baseline\Baseline baseline()
 *
 * @see BudgieManager
 */
final class Budgie extends Facade
{
    /**
     * The container binding behind the facade.
     */
    protected static function getFacadeAccessor(): string
    {
        return BudgieManager::class;
    }
}
