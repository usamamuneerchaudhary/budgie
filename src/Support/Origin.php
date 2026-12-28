<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Support;

use Illuminate\Foundation\Http\Kernel;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use ReflectionClass;
use Stringable;
use Throwable;

/**
 * The line of the app that ran a query, wrote a log entry or made a request.
 * Finding it is cheap. Turning a compiled Blade view back into its source is
 * not, so that waits until somebody reads it.
 */
final class Origin implements Stringable
{
    /** @var array<string, string> compiled "file:line" => readable location */
    private static array $described = [];

    /** @var array<string, string> name of a generated Livewire file, without extension => component name */
    private static array $components = [];

    /**
     * Point at a line in a file.
     */
    public function __construct(public readonly string $file, public readonly int $line) {}

    /**
     * The innermost app frame of the current call. Returns null when only
     * packages and the framework are involved.
     */
    public static function current(): ?self
    {
        return self::fromFrames(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS));
    }

    /**
     * Where an exception was thrown, or the innermost app frame that led to it.
     */
    public static function ofException(Throwable $exception): ?self
    {
        return self::fromFrames([
            ['file' => $exception->getFile(), 'line' => $exception->getLine()],
            ...$exception->getTrace(),
        ]);
    }

    /**
     * Remember which single-file component a generated Livewire class belongs
     * to, so its lines can be traced back to the file you wrote.
     */
    public static function rememberComponent(string $class, string $name): void
    {
        $file = (new ReflectionClass($class))->getFileName();

        if ($file !== false) {
            self::$components[Str::before(basename($file), '.')] = $name;
        }
    }

    /**
     * Pick the first frame that belongs to the app. Stops at the HTTP kernel:
     * in a test, everything outside it is the test that made the request.
     *
     * @param  array<int, array<string, mixed>>  $frames
     */
    private static function fromFrames(array $frames): ?self
    {
        foreach ($frames as $frame) {
            if (($frame['class'] ?? null) === Kernel::class) {
                return null;
            }

            $file = $frame['file'] ?? null;

            if (is_string($file) && self::belongsToApp($file)) {
                return new self($file, (int) ($frame['line'] ?? 0));
            }
        }

        return null;
    }

    /**
     * Whether a file is the app's own: not in vendor/, not Budgie itself, and
     * not a compiled view whose source is in vendor/.
     */
    private static function belongsToApp(string $file): bool
    {
        $source = self::bladeSource($file);

        if ($source !== null) {
            return ! self::inVendor($source);
        }

        return ! self::inVendor($file)
            && ! str_starts_with($file, dirname(__DIR__).DIRECTORY_SEPARATOR)
            && ! str_contains($file, "eval()'d code")
            && ! in_array($file, [base_path('artisan'), public_path('index.php')], true);
    }

    /**
     * Whether Composer installed this file. The path is taken relative to the
     * app first, so an app that itself lives under a vendor/ folder works.
     */
    private static function inVendor(string $file): bool
    {
        $file = str_starts_with($file, base_path().DIRECTORY_SEPARATOR) ? Str::after($file, base_path()) : $file;

        return str_contains($file, DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR);
    }

    /**
     * The template a compiled view was made from, read from the note Laravel
     * leaves at the end of the file. Null for any other file.
     */
    private static function bladeSource(string $file): ?string
    {
        $compiled = config('view.compiled');

        if (! is_string($compiled) || $compiled === '' || dirname($file) !== rtrim($compiled, '/\\') || ! is_file($file)) {
            return null;
        }

        return preg_match('~/\*\*PATH (.*?) ENDPATH\*\*/~', (string) file_get_contents($file), $match) ? $match[1] : null;
    }

    /**
     * The location as "path:line", relative to the project.
     */
    public function __toString(): string
    {
        return self::$described["{$this->file}:{$this->line}"] ??= $this->describe();
    }

    /**
     * Resolve compiled views to their template and shorten the path.
     */
    private function describe(): string
    {
        $source = self::bladeSource($this->file);
        $line = $source === null ? $this->line : $this->bladeLine($source);
        [$file, $line] = self::singleFileComponent($source ?? $this->file, $line);

        foreach ([base_path(), (string) getcwd()] as $root) {
            if ($root !== '' && str_starts_with($file, $root.DIRECTORY_SEPARATOR)) {
                $file = substr($file, strlen($root) + 1);

                break;
            }
        }

        return $line === null ? $file : "{$file}:{$line}";
    }

    /**
     * Livewire splits a single-file component into a generated class and view.
     * Find the component's own file, and the same line of code in it. Returns
     * the location unchanged for any other file.
     *
     * @return array{0: string, 1: int|null}
     */
    private static function singleFileComponent(string $file, ?int $line): array
    {
        $name = self::$components[Str::before(basename($file), '.')] ?? null;

        if ($name === null || ! str_contains($file, DIRECTORY_SEPARATOR.'livewire'.DIRECTORY_SEPARATOR) || ! app()->bound('livewire.finder')) {
            return [$file, $line];
        }

        try {
            $source = app('livewire.finder')->resolveSingleFileComponentPath($name);
        } catch (Throwable) {
            return [$file, $line];
        }

        if (! is_string($source) || ! is_file($source)) {
            return [$file, $line];
        }

        $generated = array_map('trim', file($file) ?: []);
        $code = $line === null ? '' : $generated[$line - 1] ?? '';

        if ($code === '') {
            return [$source, null];
        }

        $nth = count(array_keys(array_slice($generated, 0, $line), $code, true));
        $matches = array_keys(array_map('trim', file($source) ?: []), $code, true);

        return [$source, isset($matches[$nth - 1]) ? $matches[$nth - 1] + 1 : null];
    }

    /**
     * The template line behind a compiled line. Compiling adds and removes
     * lines, so this compiles the template again with a marker in front of each
     * Blade construct and reads the nearest one above. Returns null, leaving
     * just the file name, when the template cannot be mapped.
     */
    private function bladeLine(string $source): ?int
    {
        try {
            $lines = explode("\n", (string) file_get_contents($source));

            foreach ($lines as $index => $line) {
                $lines[$index] = preg_replace('/(?<![\w@{])(?=@\w|\{\{(?!--)|\{!!|<\/?x[-:]|<livewire:|<\?(?:php|=))/', '|budgie:'.($index + 1).'|', $line) ?? $line;
            }

            $compiled = explode("\n", Blade::compileString(implode("\n", $lines)));
        } catch (Throwable) {
            return null;
        }

        $found = null;

        foreach (array_slice($compiled, 0, $this->line) as $line) {
            if (preg_match_all('/\|budgie:(\d+)\|/', $line, $matches)) {
                $found = (int) end($matches[1]);
            }
        }

        return $found;
    }
}
