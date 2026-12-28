<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Usamamuneerchaudhary\Budgie\Exceptions\BudgetExceededException;
use Usamamuneerchaudhary\Budgie\Exceptions\ScalingException;
use Usamamuneerchaudhary\Budgie\Facades\Budgie;
use Usamamuneerchaudhary\Budgie\Models\Breach;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\PostController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\TelemetryController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\UnbudgetedController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

beforeEach(function () {
    $this->seedPosts(5);
});

/**
 * "path:line" of the first line in a fixture that contains the given code.
 */
function locate(string $fixture, string $code): string
{
    foreach (file(__DIR__.'/../Fixtures/'.$fixture) as $index => $line) {
        if (str_contains($line, $code)) {
            return "tests/Fixtures/{$fixture}:".($index + 1);
        }
    }

    throw new RuntimeException("[{$code}] is not in [{$fixture}].");
}

function breachMessage(string $uri): string
{
    try {
        test()->get($uri);
    } catch (BudgetExceededException $exception) {
        return $exception->getMessage();
    }

    test()->fail('Expected a BudgetExceededException.');
}

it('names the line in the app that repeats a query', function () {
    Route::get('/posts/lazy', [PostController::class, 'lazy']);

    expect(breachMessage('/posts/lazy'))
        ->toContain("(likely N+1)\n      at ".locate('Http/PostController.php', '$post->author->name'));
});

it('names the Blade template and its own line, not the compiled view', function () {
    app('view')->addLocation(__DIR__.'/../Fixtures/views');
    Route::get('/posts/view', fn () => view('origin.posts', ['title' => 'Posts', 'posts' => Post::all()]))->budgie(duplicates: 0);

    expect(breachMessage('/posts/view'))
        ->toContain('at '.locate('views/origin/posts.blade.php', '$post->author->name'))
        ->not->toContain('framework/views');
});

it('names the single-file component, not the files Livewire generates from it', function (bool $inClass, string $code) {
    if (! method_exists(app('livewire'), 'addLocation')) {
        $this->markTestSkipped('Single-file components need Livewire 4.');
    }

    Livewire::addLocation(viewPath: dirname(__DIR__).'/Fixtures/views/single-file');

    try {
        Livewire::test('lazy-orders', ['inClass' => $inClass]);
    } catch (BudgetExceededException $exception) {
        expect($exception->getMessage())->toContain(locate('views/single-file/lazy-orders.blade.php', $code));

        return;
    }

    $this->fail('Expected a BudgetExceededException.');
})->with(['template' => [false, '$post->author->name'], 'class' => [true, '=> $post->author)']]);

it('shows the most repeated query and its line when only the number of queries is limited', function () {
    Route::get('/posts/all', UnbudgetedController::class)->budgie(queries: 3);

    expect(breachMessage('/posts/all'))
        ->toContain('most repeated: select * from "authors"')
        ->toContain('at '.locate('Http/UnbudgetedController.php', '$post->author->name'));
});

it('names what broke a log, exception or http limit', function (string $method, string $fixture, string $code) {
    Http::fake();
    $controller = $fixture === 'Http/PostController.php' ? PostController::class : TelemetryController::class;
    Route::get('/activity', [$controller, $method]);

    expect(breachMessage('/activity'))->toContain('at '.locate($fixture, $code));
})->with([
    'logs' => ['chattyLogs', 'Http/TelemetryController.php', 'Log::info('],
    'exceptions' => ['reportsInALoop', 'Http/TelemetryController.php', 'throw new RuntimeException('],
    'http' => ['callsApis', 'Http/PostController.php', 'example.test/two'],
]);

it('names the line in a failed scaling check', function () {
    try {
        Budgie::assertScales(
            seed: fn (int $size) => $this->seedPosts($size),
            run: fn () => Post::all()->each(fn (Post $post) => $post->author),
        );
    } catch (ScalingException $exception) {
        expect($exception->getMessage())->toContain('at tests/Feature/OriginTest.php:'.(__LINE__ - 3));

        return;
    }

    $this->fail('Expected a ScalingException.');
});

it('stores the line with the breach', function () {
    config()->set('budgie.throw', false);
    config()->set('budgie.store.enabled', true);
    Route::get('/posts/lazy', [PostController::class, 'lazy']);

    $this->get('/posts/lazy');

    expect(Breach::query()->sole()->origin())->toBe(locate('Http/PostController.php', '$post->author->name'));
});

it('can be switched off', function () {
    config()->set('budgie.trace', false);
    Route::get('/posts/lazy', [PostController::class, 'lazy']);

    expect(breachMessage('/posts/lazy'))->toContain('likely N+1')->not->toContain('PostController.php:');
});
