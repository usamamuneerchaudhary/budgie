<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Support;

/**
 * Reduces a SQL statement to its "shape" so the same logical query matches
 * regardless of the values it was run with. This is what lets Budgie spot
 * N+1 queries: the same shape running again and again in one scope.
 */
final class QueryShape
{
    /**
     * The shape of a SQL statement, with its values replaced by placeholders.
     */
    public static function of(string $sql): string
    {
        $shape = strtolower(trim($sql));

        // Quoted string literals and numeric literals become placeholders.
        $shape = (string) preg_replace("/'(?:[^'\\\\]++|\\\\.|'')*+'/s", '?', $shape);
        $shape = (string) preg_replace('/(?<![\w"`\]])-?\b\d+(?:\.\d+)?\b/', '?', $shape);

        // Named and numbered placeholders behave like "?".
        $shape = (string) preg_replace('/(?<!:):[a-z_][a-z0-9_]*|\$\d+/', '?', $shape);

        // "in (?, ?, ?)" and "values (?, ?), (?, ?)" collapse to a single group.
        $shape = (string) preg_replace('/\(\s*\?(?:\s*,\s*\?)*+\s*\)/', '(?)', $shape);
        $shape = (string) preg_replace('/\(\?\)(?:\s*,\s*\(\?\))++/', '(?)', $shape);

        return (string) preg_replace('/\s+/', ' ', $shape);
    }
}
