<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Usamamuneerchaudhary\Budgie\Exceptions\BudgetExceededException;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\PostController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\UnbudgetedController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire\LazyPostList;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire\PostList;

beforeEach(function () {
    $this->seedPosts(5);
    app('view')->addLocation(__DIR__.'/../Fixtures/views');
    config()->set('livewire.component_layout', 'components.layouts.app');

    Route::get('/posts/lazy', [PostController::class, 'lazy']);
    Route::get('/posts/unbudgeted', UnbudgetedController::class);
    Route::get('/posts/boom', fn () => throw new RuntimeException('boom'))->budgie(queries: 1);
    Route::get('/page/eager', PostList::class);
});

it('recovers cleanly after a breach in an earlier request', function () {
    expect(fn () => $this->get('/posts/lazy'))->toThrow(BudgetExceededException::class);

    $this->get('/posts/unbudgeted')->assertOk();
});

it('recovers after a request that died with an uncaught exception', function () {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/posts/boom'))->toThrow(RuntimeException::class, 'boom');
    expect(fn () => $this->get('/posts/lazy'))->toThrow(BudgetExceededException::class);
});

it('meters full-page Livewire routes through the component budget only', function () {
    $this->get('/page/eager')->assertOk()->assertSee('5 authors');
});

it('enforces the component budget on full-page Livewire routes', function () {
    Route::get('/page/lazy', LazyPostList::class);

    $this->get('/page/lazy');
})->throws(BudgetExceededException::class, 'Livewire component ['.LazyPostList::class.']');

it('reports every breach in a request, not just the first', function () {
    Route::get('/page/both', LazyPostList::class)->budgie(queries: 4);

    try {
        $this->get('/page/both');
    } catch (BudgetExceededException $exception) {
        expect($exception->others)->toHaveCount(1)
            ->and($exception->getMessage())
            ->toContain('Livewire component ['.LazyPostList::class.']')
            ->toContain('Route [GET /page/both (LazyPostList)]');

        return;
    }

    $this->fail('Expected a BudgetExceededException.');
});
