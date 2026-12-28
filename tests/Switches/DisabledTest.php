<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Usamamuneerchaudhary\Budgie\Exceptions\BudgetExceededException;
use Usamamuneerchaudhary\Budgie\Facades\Budgie;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\PostController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;
use Usamamuneerchaudhary\Budgie\Tests\Switches\DisabledTestCase;

/** BUDGIE_ENABLED=false before the application starts. */
uses(DisabledTestCase::class);

it('enforces no budgets while disabled', function () {
    $this->seedPosts(5);
    Route::get('/posts/lazy', [PostController::class, 'lazy']);

    $this->get('/posts/lazy')->assertOk();
});

it('still fails an explicit assertion while disabled', function () {
    Budgie::assertWithin(fn () => Post::query()->count(), queries: 0);
})->throws(BudgetExceededException::class, 'queries: 1 / 0');

it('enforces budgets again after enable()', function () {
    $this->seedPosts(5);
    Route::get('/posts/lazy', [PostController::class, 'lazy']);

    Budgie::enable();

    $this->get('/posts/lazy');
})->throws(BudgetExceededException::class);
