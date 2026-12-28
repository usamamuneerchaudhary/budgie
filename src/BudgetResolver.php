<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use ReflectionClass;
use ReflectionMethod;
use Usamamuneerchaudhary\Budgie\Attributes\Budgie as BudgieAttribute;
use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;

/**
 * Works out the budget for a piece of code, layering (least to most specific):
 *
 *   config defaults → registered defaults (e.g. Filament panels) → class attribute
 *   (parents first) → method attribute
 */
final class BudgetResolver
{
    /** @var array<string, Budget|null> */
    private array $attributeCache = [];

    /** @var list<Closure(class-string, ScopeKind): ?Budget> */
    private array $defaultResolvers = [];

    /**
     * Read the default budgets from the given config.
     */
    public function __construct(private readonly Config $config) {}

    /**
     * Register a callback that supplies a default budget for some classes,
     * for example every page in a Filament panel.
     *
     * @param  Closure(class-string, ScopeKind): ?Budget  $resolver
     */
    public function registerDefault(Closure $resolver): void
    {
        $this->defaultResolvers[] = $resolver;
    }

    /**
     * Returns null when nothing declares a budget for this code. A budget with
     * no limits at all (a bare #[Budgie]) is still a budget: it is guarded by
     * its recorded baseline.
     *
     * @param  class-string|null  $class
     */
    public function resolve(ScopeKind $kind, ?string $class = null, ?string $method = null, ?Budget $explicit = null): ?Budget
    {
        $layers = [$this->configDefault($kind)];

        if ($class !== null && class_exists($class)) {
            if ($kind !== ScopeKind::LivewireAction) {
                foreach ($this->defaultResolvers as $resolver) {
                    $layers[] = $resolver($class, $kind);
                }

                $layers[] = $this->classAttribute($class);
            }

            if ($method !== null) {
                $layers[] = $this->methodAttribute($class, $method);
            }
        }

        $layers[] = $explicit;
        $layers = array_filter($layers, static fn (?Budget $layer): bool => $layer !== null);

        if ($layers === []) {
            return null;
        }

        return array_reduce($layers, static fn (Budget $budget, Budget $layer): Budget => $budget->mergeWith($layer), new Budget);
    }

    /**
     * Whether the code declares its own budget (attribute or explicit), as opposed
     * to only inheriting a config default.
     *
     * @param  class-string|null  $class
     */
    public function isDeclared(?string $class, ?string $method = null, ?Budget $explicit = null): bool
    {
        if ($explicit !== null) {
            return true;
        }

        if ($class === null || ! class_exists($class)) {
            return false;
        }

        return $this->classAttribute($class) !== null
            || ($method !== null && $this->methodAttribute($class, $method) !== null);
    }

    /**
     * The default budget for a kind of scope from budgie.defaults, if any.
     */
    public function configDefault(ScopeKind $kind): ?Budget
    {
        $key = $kind->defaultsKey();

        if ($key === null) {
            return null;
        }

        /** @var array<string, mixed>|bool|null $limits */
        $limits = $this->config->get("budgie.defaults.{$key}");

        // `true` means "guard these with their baseline, no fixed limits".
        if ($limits === true) {
            return new Budget;
        }

        return is_array($limits) ? Budget::fromArray($limits) : null;
    }

    /**
     * The budget from #[Budgie] on a class, layered on top of those on its parents.
     *
     * @param  class-string  $class
     */
    public function classAttribute(string $class): ?Budget
    {
        $key = $class;

        if (array_key_exists($key, $this->attributeCache)) {
            return $this->attributeCache[$key];
        }

        $lineage = [];
        $reflection = new ReflectionClass($class);

        do {
            $lineage[] = $reflection;
        } while ($reflection = $reflection->getParentClass());

        $budget = null;

        foreach (array_reverse($lineage) as $ancestor) {
            $attribute = $ancestor->getAttributes(BudgieAttribute::class)[0] ?? null;

            if ($attribute !== null) {
                $budget = ($budget ?? new Budget)->mergeWith($attribute->newInstance()->toBudget());
            }
        }

        return $this->attributeCache[$key] = $budget;
    }

    /**
     * The budget from #[Budgie] on a method, if it has one.
     *
     * @param  class-string  $class
     */
    public function methodAttribute(string $class, string $method): ?Budget
    {
        $key = "{$class}@{$method}";

        if (array_key_exists($key, $this->attributeCache)) {
            return $this->attributeCache[$key];
        }

        if (! method_exists($class, $method)) {
            return $this->attributeCache[$key] = null;
        }

        $attribute = (new ReflectionMethod($class, $method))->getAttributes(BudgieAttribute::class)[0] ?? null;

        return $this->attributeCache[$key] = $attribute?->newInstance()->toBudget();
    }

    /**
     * Forget the attributes read so far.
     */
    public function flush(): void
    {
        $this->attributeCache = [];
    }
}
