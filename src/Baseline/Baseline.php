<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Baseline;

use Illuminate\Contracts\Config\Repository as Config;
use Usamamuneerchaudhary\Budgie\Budget;
use Usamamuneerchaudhary\Budgie\Exceptions\InvalidBaselineException;

/**
 * The committed baseline file: what each budgeted route, component, job and
 * command actually spent the last time the baseline was recorded.
 *
 *     BUDGIE_RECORD=true vendor/bin/pest
 *
 * Limits left out of #[Budgie] are then enforced as "baseline + tolerance",
 * so code is held to what it does today without anyone picking numbers.
 */
final class Baseline
{
    /** Metrics a baseline can guard. Time is left out: it is too noisy to baseline. */
    public const array METRICS = ['queries', 'duplicates', 'http', 'logs', 'exceptions', 'events'];

    /** @var array<string, array{mtime: int|false, targets: array<string, array<string, int>>}> */
    private static array $cache = [];

    /**
     * Read the baseline settings from the given config.
     */
    public function __construct(private readonly Config $config) {}

    /**
     * Whether open limits are filled from the baseline.
     */
    public function enabled(): bool
    {
        return (bool) $this->config->get('budgie.baseline.enabled', true);
    }

    /**
     * Whether this run records a new baseline instead of enforcing the old one.
     * Only ever true in tests, so a BUDGIE_RECORD left in .env cannot switch the
     * baseline off, or overwrite it, while the app is being used.
     */
    public function recording(): bool
    {
        return app()->runningUnitTests() && (bool) $this->config->get('budgie.baseline.record', false);
    }

    /**
     * The full path of the baseline file.
     */
    public function path(): string
    {
        return (string) $this->config->get('budgie.baseline.path', base_path('budgie-baseline.json'));
    }

    /**
     * The recorded values of one target, or null when it was never recorded.
     *
     * @return array<string, int>|null metric => recorded value
     */
    public function for(string $target): ?array
    {
        return $this->targets()[$target] ?? null;
    }

    /**
     * Every recorded target, read again only when the file has changed.
     *
     * @return array<string, array<string, int>>
     */
    public function targets(): array
    {
        $path = $this->path();

        clearstatcache(true, $path);
        $mtime = @filemtime($path);

        if (isset(self::$cache[$path]) && self::$cache[$path]['mtime'] === $mtime) {
            return self::$cache[$path]['targets'];
        }

        return (self::$cache[$path] = ['mtime' => $mtime, 'targets' => self::read($path)])['targets'];
    }

    /**
     * Fill the limits a budget leaves open with "baseline + tolerance".
     */
    public function apply(string $target, Budget $budget): Budget
    {
        if (! $this->enabled() || $this->recording()) {
            return $budget;
        }

        $recorded = $this->for($target);

        if ($recorded === null) {
            return $budget;
        }

        $limits = [];
        $baselines = [];

        foreach (self::METRICS as $metric) {
            if (isset($recorded[$metric])) {
                $baselines[$metric] = $recorded[$metric];
                $limits[$metric] = $recorded[$metric] + $this->tolerance($metric, $recorded[$metric]);
            }
        }

        return $budget->withBaseline($limits, $baselines);
    }

    /**
     * How far a metric may go over its baseline: the larger of the absolute and percentage allowance.
     */
    public function tolerance(string $metric, int $baseline): int
    {
        $absolute = (int) $this->config->get("budgie.baseline.tolerance.{$metric}.absolute", 0);
        $percent = (float) $this->config->get("budgie.baseline.tolerance.{$metric}.percent", 0);

        return max($absolute, (int) ceil($baseline * $percent / 100));
    }

    /**
     * Read the recorded targets. A missing or empty file has none.
     *
     * @return array<string, array<string, int>>
     *
     * @throws InvalidBaselineException when the file is not valid
     */
    public static function read(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        return self::parse((string) file_get_contents($path), $path);
    }

    /**
     * Turn the contents of a baseline file into its targets.
     *
     * @return array<string, array<string, int>>
     *
     * @throws InvalidBaselineException when the contents are not valid
     */
    public static function parse(string $contents, string $path): array
    {
        if (trim($contents) === '') {
            return [];
        }

        $data = json_decode($contents, true);

        if (! is_array($data) || ! is_array($data['targets'] ?? null)) {
            throw InvalidBaselineException::forPath($path);
        }

        /** @var array<string, array<string, int>> */
        return $data['targets'];
    }

    /**
     * Forget the baseline files read so far.
     */
    public static function forgetCache(): void
    {
        self::$cache = [];
    }
}
