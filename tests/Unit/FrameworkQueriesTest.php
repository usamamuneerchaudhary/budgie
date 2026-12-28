<?php

declare(strict_types=1);

use Usamamuneerchaudhary\Budgie\Support\FrameworkQueries;

it('recognises framework tables however they are quoted', function (string $sql) {
    expect(FrameworkQueries::matches($sql, ['cache', 'sessions'], 'app_'))->toBeTrue();
})->with([
    'select * from "cache" where "key" in (?)',
    'select * from `app_sessions` where `id` = ? limit 1',
    'update "public"."sessions" set "payload" = ? where "id" = ?',
    'insert into [cache] ([key]) values (?)',
    'delete from "cache" where "key" = ?',
]);

it('leaves the tables of the app alone', function (string $sql) {
    expect(FrameworkQueries::matches($sql, ['cache', 'sessions']))->toBeFalse();
})->with([
    'select * from "cache_reports"',
    'select * from "training_sessions"',
    'select * from "posts" where "title" = \'from cache\'',
    'select 1',
]);

it('only lists tables whose driver is in use', function () {
    config()->set('cache.stores', ['redis' => ['driver' => 'redis'], 'db' => ['driver' => 'database', 'table' => 'app_cache']]);
    config()->set('session.driver', 'redis');
    config()->set('queue.default', 'redis');

    expect(FrameworkQueries::tables(app('config')))->toBe(['app_cache', 'cache_locks']);

    config()->set('session.driver', 'database');
    config()->set('session.table', 'sessions');
    config()->set('queue.default', 'database');
    config()->set('queue.connections.database', ['driver' => 'database', 'table' => 'jobs']);

    expect(FrameworkQueries::tables(app('config')))->toBe(['app_cache', 'cache_locks', 'sessions', 'jobs']);
});
