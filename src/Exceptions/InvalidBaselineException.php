<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Exceptions;

use RuntimeException;

/**
 * The baseline file exists but cannot be read, for example after a bad merge.
 * Treating that as "no baseline" would quietly switch every baseline off.
 */
final class InvalidBaselineException extends RuntimeException
{
    /**
     * Name the file and say how to repair it.
     */
    public static function forPath(string $path): self
    {
        return new self("Budgie: the baseline file [{$path}] is not valid. Resolve any merge conflict in it, or delete it and record again: BUDGIE_RECORD=true vendor/bin/pest");
    }
}
