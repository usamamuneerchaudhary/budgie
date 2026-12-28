<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Support;

use Illuminate\Contracts\Config\Repository as Config;

/**
 * Recognises the queries Laravel's own database cache, session and queue
 * drivers run. Tests usually use the array and sync drivers, so counting these
 * would make the same code look worse in production than in its baseline, and
 * reading two cache keys would look like an N+1.
 */
final class FrameworkQueries
{
    /**
     * The tables used by the database drivers this app has switched on. A table
     * is only listed when its driver is in use, so an app with its own `jobs`
     * table and a Redis queue still gets those queries counted.
     *
     * @return list<string>
     */
    public static function tables(Config $config): array
    {
        $tables = [];

        /** @var array<string, array<string, mixed>> $stores */
        $stores = (array) $config->get('cache.stores', []);

        foreach ($stores as $store) {
            if (($store['driver'] ?? null) === 'database') {
                $tables[] = $store['table'] ?? 'cache';
                $tables[] = $store['lock_table'] ?? 'cache_locks';
            }
        }

        if ($config->get('session.driver') === 'database') {
            $tables[] = $config->get('session.table', 'sessions');
        }

        $queue = $config->get('queue.default');

        if ($config->get("queue.connections.{$queue}.driver") === 'database') {
            $tables[] = $config->get("queue.connections.{$queue}.table", 'jobs');
        }

        return array_values(array_unique(array_filter($tables, 'is_string')));
    }

    /**
     * Whether a statement works on one of the given tables. Looks at the first
     * table the statement names, ignoring quotes, the schema and the prefix.
     *
     * @param  list<string>  $tables
     */
    public static function matches(string $sql, array $tables, string $prefix = ''): bool
    {
        if ($tables === [] || ! preg_match('/\b(?:from|into|update)\s+([`"\[\]\w.]+)/i', $sql, $match)) {
            return false;
        }

        $segments = explode('.', str_replace(['`', '"', '[', ']'], '', $match[1]));
        $table = end($segments);

        if ($prefix !== '' && str_starts_with($table, $prefix)) {
            $table = substr($table, strlen($prefix));
        }

        return in_array($table, $tables, true);
    }
}
