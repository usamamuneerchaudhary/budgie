<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Usamamuneerchaudhary\Budgie\Baseline\Baseline;
use Usamamuneerchaudhary\Budgie\Baseline\BaselineRecorder;
use Usamamuneerchaudhary\Budgie\Events\BudgetExceeded;
use Usamamuneerchaudhary\Budgie\Exceptions\BudgetExceededException;
use Usamamuneerchaudhary\Budgie\Exceptions\InvalidBaselineException;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\BaselineController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\UnbudgetedController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire\BaselinedPostList;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

const INDEX = 'GET /baseline (BaselineController@index)';
const STRICT = 'GET /baseline/strict (BaselineController@strict)';

function writeBaseline(array $targets): void
{
    file_put_contents(config('budgie.baseline.path'), json_encode(['version' => 1, 'targets' => $targets]));
    Baseline::forgetCache();
}

function recordedBaseline(): array
{
    BaselineRecorder::flush();

    return json_decode((string) file_get_contents(config('budgie.baseline.path')), true);
}

beforeEach(function () {
    $this->seedPosts(5); // a lazy loop over 5 posts: 6 queries, the author query repeated 5 times

    config()->set('budgie.baseline.path', sys_get_temp_dir().'/budgie-baseline-'.uniqid().'.json');
    Baseline::forgetCache();

    Route::get('/baseline', [BaselineController::class, 'index']);
    Route::get('/baseline/strict', [BaselineController::class, 'strict']);
    Route::get('/baseline/macro', UnbudgetedController::class)->budgie();
    Route::get('/baseline/plain', UnbudgetedController::class);
});

afterEach(function () {
    BaselineRecorder::flush();
    @unlink(config('budgie.baseline.path'));
});

it('enforces nothing on a bare attribute until a baseline is recorded', function () {
    $this->get('/baseline')->assertOk();
});

it('writes the baseline file when recording', function () {
    config()->set('budgie.baseline.record', true);

    $this->get('/baseline')->assertOk();
    $this->get('/baseline/macro')->assertOk();
    $this->get('/baseline/plain')->assertOk();

    $file = recordedBaseline();

    expect($file['version'])->toBe(1)
        ->and($file['targets'])->toBe([
            INDEX => ['duplicates' => 4, 'events' => 6, 'exceptions' => 0, 'http' => 0, 'logs' => 0, 'queries' => 6],
            'GET /baseline/macro (UnbudgetedController)' => ['duplicates' => 4, 'events' => 6, 'exceptions' => 0, 'http' => 0, 'logs' => 0, 'queries' => 6],
        ]);
});

it('holds code to its baseline plus tolerance', function () {
    writeBaseline([INDEX => ['queries' => 2, 'duplicates' => 0, 'http' => 0]]);

    try {
        $this->get('/baseline');
    } catch (BudgetExceededException $exception) {
        expect($exception->getMessage())
            ->toContain('queries: 6 / 4 (+2), baseline 2 + 2 tolerance')
            ->toContain('duplicates: 4 / 0 (+4), baseline 0')
            ->toContain('BUDGIE_RECORD=true vendor/bin/pest');

        return;
    }

    $this->fail('Expected a BudgetExceededException.');
});

it('lets code within its baseline and tolerance through', function () {
    writeBaseline([INDEX => ['queries' => 5, 'duplicates' => 4, 'http' => 0]]);

    $this->get('/baseline')->assertOk();
});

it('lets limits on the attribute win over the baseline', function () {
    writeBaseline([STRICT => ['queries' => 6, 'duplicates' => 4, 'http' => 0]]);

    $this->get('/baseline/strict');
})->throws(BudgetExceededException::class, 'duplicates: 4 / 0 (+4)');

it('does not enforce baselines while recording, but still enforces fixed limits', function () {
    config()->set('budgie.baseline.record', true);
    writeBaseline([INDEX => ['queries' => 1, 'duplicates' => 0, 'http' => 0]]);

    $this->get('/baseline')->assertOk();

    expect(fn () => $this->get('/baseline/strict'))->toThrow(BudgetExceededException::class);
});

it('never records outside of tests, and keeps enforcing the baseline', function () {
    Event::fake([BudgetExceeded::class]);
    config()->set('budgie.baseline.record', true);
    writeBaseline([INDEX => ['queries' => 1, 'duplicates' => 0, 'http' => 0]]);
    $this->app['env'] = 'production';

    $this->get('/baseline')->assertOk();

    expect(recordedBaseline()['targets'])->toBe([INDEX => ['queries' => 1, 'duplicates' => 0, 'http' => 0]]);
    Event::assertDispatched(BudgetExceeded::class);
});

it('keeps the highest value seen and leaves targets it did not run alone', function () {
    writeBaseline(['GET /elsewhere (OtherController)' => ['queries' => 3, 'duplicates' => 0, 'http' => 0]]);
    config()->set('budgie.baseline.record', true);

    $this->seedPosts(2);           // 7 posts now: 8 queries
    $this->get('/baseline');
    Post::query()->limit(3)->delete();
    $this->get('/baseline');       // 4 posts: 5 queries

    expect(recordedBaseline()['targets'])->toBe([
        INDEX => ['duplicates' => 6, 'events' => 8, 'exceptions' => 0, 'http' => 0, 'logs' => 0, 'queries' => 8],
        'GET /elsewhere (OtherController)' => ['duplicates' => 0, 'http' => 0, 'queries' => 3],
    ]);
});

it('baselines Livewire components', function () {
    writeBaseline([BaselinedPostList::class => ['queries' => 2, 'duplicates' => 0, 'http' => 0]]);

    Livewire::test(BaselinedPostList::class);
})->throws(BudgetExceededException::class, 'baseline 2');

it('baselines every route when the routes default is true', function () {
    config()->set('budgie.defaults.routes', true);
    config()->set('budgie.baseline.record', true);

    $this->get('/baseline/plain');

    expect(recordedBaseline()['targets'])->toHaveKey('GET /baseline/plain (UnbudgetedController)');
});

it('can be switched off', function () {
    config()->set('budgie.baseline.enabled', false);
    writeBaseline([INDEX => ['queries' => 1, 'duplicates' => 0, 'http' => 0]]);

    $this->get('/baseline')->assertOk();
});

it('shows baselines in the coverage report and only counts enforced budgets', function () {
    config()->set('budgie.coverage.paths', []);
    $this->withoutMockingConsoleOutput();

    $this->artisan('budgie:coverage', ['--json' => true]);
    $before = collect(json_decode(Artisan::output(), true)['entries'])->keyBy('target');

    writeBaseline([INDEX => ['queries' => 6, 'duplicates' => 4, 'http' => 0]]);

    $this->artisan('budgie:coverage', ['--json' => true]);
    $after = collect(json_decode(Artisan::output(), true)['entries'])->keyBy('target');

    expect($before[INDEX]['covered'])->toBeFalse()
        ->and($before[INDEX]['source'])->toBe('attribute')
        ->and($after[INDEX]['covered'])->toBeTrue()
        ->and($after[INDEX]['baseline'])->toBe('queries 6, duplicates 4, http 0')
        ->and($after[STRICT]['covered'])->toBeTrue()
        ->and($after[STRICT]['limits'])->toBe('duplicates: 0');
});

it('fails the test when the baseline file is not valid', function () {
    file_put_contents(config('budgie.baseline.path'), "<<<<<<< HEAD\n{\"targets\": {}}");

    $this->get('/baseline');
})->throws(InvalidBaselineException::class, 'Resolve any merge conflict');

it('keeps serving requests in production when the baseline file is not valid', function () {
    config()->set('budgie.throw', false);
    file_put_contents(config('budgie.baseline.path'), '<<<<<<< HEAD');

    $this->get('/baseline')->assertOk();
});

it('fails the coverage command when the baseline file is not valid', function () {
    file_put_contents(config('budgie.baseline.path'), '<<<<<<< HEAD');

    $this->artisan('budgie:coverage')->assertFailed();

    unlink(config('budgie.baseline.path'));
});

it('refuses to record over a baseline file it cannot read', function () {
    $path = config('budgie.baseline.path');
    file_put_contents($path, '<<<<<<< HEAD');
    config()->set('budgie.baseline.record', true);
    $this->get('/baseline')->assertOk();

    expect(fn () => BaselineRecorder::flush())->toThrow(InvalidBaselineException::class)
        ->and(file_get_contents($path))->toBe('<<<<<<< HEAD');

    unlink($path);
});

it('baselines single-file Livewire components by name, not by their compiled path', function () {
    if (! method_exists(app('livewire'), 'addLocation')) {
        $this->markTestSkipped('Single-file components need Livewire 4.');
    }

    Livewire::addLocation(viewPath: __DIR__.'/../Fixtures/views/single-file');
    config()->set('budgie.baseline.record', true);

    Livewire::test('orders')->assertSee('5 orders');

    expect(array_keys(recordedBaseline()['targets']))->toBe(['orders']);
});
