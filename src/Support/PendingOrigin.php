<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Support;

use Closure;

/**
 * An origin that is only looked up when a meter asks for it, and at most once
 * however many nested meters do.
 */
final class PendingOrigin
{
    private bool $resolved = false;

    private ?Origin $origin = null;

    /**
     * Hold on to the lookup without running it.
     *
     * @param  Closure(): ?Origin  $resolver
     */
    public function __construct(private readonly Closure $resolver) {}

    /**
     * Walk the stack on the first call and remember the answer.
     */
    public function resolve(): ?Origin
    {
        if (! $this->resolved) {
            $this->resolved = true;
            $this->origin = ($this->resolver)();
        }

        return $this->origin;
    }
}
