<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Usamamuneerchaudhary\Budgie\Facades\Budgie;
use Usamamuneerchaudhary\Budgie\Tests\Switches\SwitchesOffTestCase;

/**
 * watch.* is read when Budgie boots, so these tests switch it off before the
 * application starts.
 */
uses(SwitchesOffTestCase::class);

it('stops counting logs, exceptions and other activity when switched off', function () {
    $report = Budgie::measure(function () {
        Log::info('not counted');
        report(new RuntimeException('not counted'));
        Cache::put('key', 'value');
    });

    expect($report->logs)->toBe(0)
        ->and($report->exceptions)->toBe(0)
        ->and($report->activity)->toBe(['cache' => 0, 'mail' => 0, 'notifications' => 0, 'jobs' => 0]);
});
