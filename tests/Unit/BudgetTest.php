<?php

declare(strict_types=1);

use Usamamuneerchaudhary\Budgie\Budget;
use Usamamuneerchaudhary\Budgie\Enums\ScopeKind;
use Usamamuneerchaudhary\Budgie\Meter;

it('layers a more specific budget on top', function () {
    $merged = Budget::make(queries: 20, ms: 500)->mergeWith(Budget::make(queries: 5, duplicates: 0));

    expect($merged->toArray())->toBe(['queries' => 5, 'duplicates' => 0, 'ms' => 500]);
});

it('builds from arrays and ignores empty ones', function () {
    expect(Budget::fromArray(null))->toBeNull()
        ->and(Budget::fromArray([]))->toBeNull()
        ->and(Budget::fromArray(['queries' => null]))->toBeNull()
        ->and(Budget::fromArray(['queries' => '10'])?->queries)->toBe(10);
});

it('rejects negative limits', function () {
    Budget::make(queries: -1);
})->throws(InvalidArgumentException::class);

it('reports violations, counting duplicates beyond the first run', function () {
    $meter = new Meter(ScopeKind::Manual, 'test', Budget::make(queries: 3, duplicates: 1));

    $meter->recordQuery('select * from posts', 1.0);
    foreach (range(1, 4) as $id) {
        $meter->recordQuery("select * from authors where id = {$id}", 1.0);
    }

    $report = $meter->stop();

    expect($report->queries)->toBe(5)
        ->and($report->duplicates())->toBe(3)
        ->and($report->mostRepeatedQuery())->toBe('select * from authors where id = ?')
        ->and(collect($report->violations())->pluck('metric')->all())->toBe(['queries', 'duplicates'])
        ->and($report->summary())
        ->toContain('queries: 5 / 3 (+2)')
        ->toContain('select * from authors where id = ? ran 4 times (likely N+1)');
});

it('passes when every metric is within budget', function () {
    $meter = new Meter(ScopeKind::Manual, 'test', Budget::make(queries: 2, duplicates: 0, http: 1));
    $meter->recordQuery('select 1', 0.1);
    $meter->recordHttp();

    expect($meter->stop()->passed())->toBeTrue();
});
