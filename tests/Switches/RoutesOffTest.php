<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Usamamuneerchaudhary\Budgie\Exceptions\BudgetExceededException;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\PostController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire\LazyPostList;
use Usamamuneerchaudhary\Budgie\Tests\Switches\RoutesOffTestCase;

/** watch.routes is off, the rest is on. */
uses(RoutesOffTestCase::class);

beforeEach(function () {
    $this->seedPosts(5);
});

it('does not enforce route budgets', function () {
    Route::get('/posts/lazy', [PostController::class, 'lazy']);

    $this->get('/posts/lazy')->assertOk();
});

it('still fails the test when a Livewire component in a request goes over', function () {
    app('view')->addLocation(__DIR__.'/../Fixtures/views');
    config()->set('livewire.component_layout', 'components.layouts.app');
    Route::get('/page/lazy', LazyPostList::class);

    $this->get('/page/lazy');
})->throws(BudgetExceededException::class, 'Livewire component ['.LazyPostList::class.']');
