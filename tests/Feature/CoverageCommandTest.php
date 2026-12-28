<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\PostController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\UnbudgetedController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire\PostList;

beforeEach(function () {
    Route::get('/posts/lazy', [PostController::class, 'lazy']);
    Route::get('/posts/inherited', [PostController::class, 'inherited']);
    Route::get('/posts/unbudgeted', UnbudgetedController::class);
    Route::get('/posts/closure', fn () => 'ok')->budgie(queries: 2);

    config()->set('budgie.coverage.paths', [realpath(__DIR__.'/../Fixtures')]);
});

it('lists routes, components, jobs and commands with their budgets', function () {
    $this->withoutMockingConsoleOutput();

    expect($this->artisan('budgie:coverage'))->toBe(0);

    expect(Artisan::output())
        ->toContain('GET /posts/lazy (PostController@lazy)')
        ->toContain('queries: 3, duplicates: 0')
        ->toContain('Fixtures\Livewire\PostList')
        ->toContain('Fixtures\Jobs\LoadPostsJob')
        ->toContain('Fixtures\Commands\ReportPostsCommand')
        ->toContain('Budget coverage:')
        ->not->toContain('storage/{path}');
});

it('reports coverage as json', function () {
    $this->withoutMockingConsoleOutput();
    $this->artisan('budgie:coverage', ['--json' => true]);
    $report = json_decode(Artisan::output(), true);

    $byTarget = collect($report['entries'])->keyBy('target');

    expect($byTarget['GET /posts/lazy (PostController@lazy)']['source'])->toBe('attribute')
        ->and($byTarget['GET /posts/inherited (PostController@inherited)']['limits'])->toBe('queries: 20')
        ->and($byTarget['GET /posts/unbudgeted (UnbudgetedController)']['source'])->toBeNull()
        ->and($byTarget['GET /posts/closure (Closure)']['source'])->toBe('attribute')
        ->and($byTarget['Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire\PostActions']['source'])->toBeNull()
        ->and($byTarget['Usamamuneerchaudhary\Budgie\Tests\Fixtures\Jobs\LoadPostsJob']['limits'])->toBe('queries: 2')
        ->and($byTarget['Usamamuneerchaudhary\Budgie\Tests\Fixtures\Commands\ReportPostsCommand']['source'])->toBe('attribute')
        ->and($byTarget->keys()->contains(fn (string $target) => str_contains($target, 'Models\\')))->toBeFalse();
});

it('counts config defaults as covered unless --strict is used', function () {
    config()->set('budgie.defaults.routes', ['queries' => 50]);
    $this->withoutMockingConsoleOutput();

    $this->artisan('budgie:coverage', ['--json' => true]);
    $loose = json_decode(Artisan::output(), true);

    $this->artisan('budgie:coverage', ['--json' => true, '--strict' => true]);
    $strict = json_decode(Artisan::output(), true);

    expect($loose['covered'])->toBeGreaterThan($strict['covered']);
});

it('fails when coverage is below --min', function () {
    $this->artisan('budgie:coverage', ['--min' => 100])->assertFailed();
    $this->artisan('budgie:coverage', ['--min' => 10])->assertSuccessful();
});

it('can list only what is missing a budget', function () {
    $this->withoutMockingConsoleOutput();
    $this->artisan('budgie:coverage', ['--uncovered' => true]);

    expect(Artisan::output())
        ->toContain('UnbudgetedController')
        ->not->toContain('PostController@lazy');
});

it('lists Route::view() pages', function () {
    Route::view('/about', 'about');
    $this->withoutMockingConsoleOutput();
    $this->artisan('budgie:coverage', ['--json' => true]);

    expect(array_column(json_decode(Artisan::output(), true)['entries'], 'target'))->toContain('GET /about (ViewController)');
});

it('lists a full-page component once, under its route', function () {
    Route::get('/posts', PostList::class);
    $this->withoutMockingConsoleOutput();
    $this->artisan('budgie:coverage', ['--json' => true]);

    expect(array_column(json_decode(Artisan::output(), true)['entries'], 'target'))
        ->toContain('GET /posts (PostList)')
        ->not->toContain(PostList::class);
});

it('finds classes with the attribute on the same line, and skips ones it cannot load', function () {
    $this->withoutMockingConsoleOutput();

    expect($this->artisan('budgie:coverage'))->toBe(0)
        ->and(Artisan::output())
        ->toContain('CountPostsListener')
        ->toContain('Skipped Unloadable/NeedsMissingPackage.php');
});

it('keeps the json output valid when coverage is below --min', function () {
    $this->withoutMockingConsoleOutput();

    expect($this->artisan('budgie:coverage', ['--json' => true, '--min' => 100]))->toBe(1)
        ->and(json_decode(Artisan::output(), true))->toBeArray();
});
