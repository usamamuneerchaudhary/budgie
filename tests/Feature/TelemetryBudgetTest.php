<?php

declare(strict_types=1);

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Usamamuneerchaudhary\Budgie\Exceptions\BudgetExceededException;
use Usamamuneerchaudhary\Budgie\Facades\Budgie;
use Usamamuneerchaudhary\Budgie\Models\Breach;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\IgnoredException;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\TelemetryController;

beforeEach(function () {
    $this->seedPosts(5);

    config()->set('mail.default', 'array');
    config()->set('cache.default', 'array');
    config()->set('queue.connections.database', [
        'driver' => 'database', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90,
    ]);

    Schema::create('jobs', function (Blueprint $table): void {
        $table->id();
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });

    Route::get('/telemetry/logs', [TelemetryController::class, 'chattyLogs']);
    Route::get('/telemetry/exceptions', [TelemetryController::class, 'reportsInALoop']);
    Route::get('/telemetry/busy', [TelemetryController::class, 'busy']);
    Route::get('/telemetry/ignored', [TelemetryController::class, 'reportsIgnoredExceptions']);
});

it('counts log entries', function () {
    $this->get('/telemetry/logs');
})->throws(BudgetExceededException::class, 'logs: 5 / 2 (+3)');

it('counts reported exceptions', function () {
    $this->get('/telemetry/exceptions');
})->throws(BudgetExceededException::class, 'exceptions: 5 / 0 (+5)');

it('does not count exceptions the handler does not report', function () {
    app(ExceptionHandler::class)->dontReport(IgnoredException::class);

    $this->get('/telemetry/ignored')->assertOk();
});

it('estimates monitoring events and shows what they are made of', function () {
    try {
        $this->get('/telemetry/busy');
    } catch (BudgetExceededException $exception) {
        $report = $exception->report;

        expect($report->events())->toBe(8)
            ->and($report->eventBreakdown())->toBe([
                'queries' => 2,
                'logs' => 1,
                'cache' => 3,
                'mail' => 1,
                'jobs' => 1,
            ])
            ->and($exception->getMessage())
            ->toContain('events: 8 / 6 (+2)')
            ->toContain('queries 2, logs 1, cache 3, mail 1, jobs 1');

        return;
    }

    $this->fail('Expected a BudgetExceededException.');
});

it('does not count its own breach logging', function () {
    config()->set('budgie.throw', false);
    config()->set('budgie.store.enabled', true);

    $this->get('/telemetry/logs');
    $this->get('/telemetry/logs');

    expect(Breach::query()->pluck('logs')->all())->toBe([5, 5]);
});

it('stores the new metrics on breaches', function () {
    config()->set('budgie.throw', false);
    config()->set('budgie.store.enabled', true);

    $this->get('/telemetry/exceptions');

    $breach = Breach::query()->sole();

    expect($breach->exceptions)->toBe(5)
        ->and($breach->metricsOver())->toBe('exceptions')
        // 1 query, 5 reported exceptions, and the 5 log entries Laravel writes for them
        ->and($breach->logs)->toBe(5)
        ->and($breach->events)->toBe(11);
});

it('asserts on the new metrics in a measured block', function () {
    $report = Budgie::assertWithin(fn () => Log::info('one'), logs: 1, exceptions: 0, events: 1);

    expect($report->logs)->toBe(1)->and($report->events())->toBe(1);

    Budgie::assertWithin(fn () => [Log::info('one'), Log::info('two')], logs: 1);
})->throws(BudgetExceededException::class, 'logs: 2 / 1');
