<?php

declare(strict_types=1);

use Usamamuneerchaudhary\Budgie\Exceptions\BudgetExceededException;
use Usamamuneerchaudhary\Budgie\Facades\Budgie;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

beforeEach(function () {
    $this->seedPosts(3);
});

it('measures a block of code without enforcing anything', function () {
    $report = Budgie::measure(fn () => Post::all()->each(fn (Post $post) => $post->author));

    expect($report->queries)->toBe(4)
        ->and($report->duplicates())->toBe(2)
        ->and($report->passed())->toBeTrue();
});

it('asserts a block stays within limits', function () {
    $report = Budgie::assertWithin(fn () => Post::with('author')->get(), queries: 2, duplicates: 0);

    expect($report->queries)->toBe(2);
});

it('throws when an asserted block goes over', function () {
    Budgie::assertWithin(fn () => Post::all()->each(fn (Post $post) => $post->author), queries: 2, target: 'post listing');
})->throws(BudgetExceededException::class, 'Measured block [post listing] went over budget');

it('nests: an outer scope also counts what inner scopes spend', function () {
    $inner = null;

    $outer = Budgie::measure(function () use (&$inner) {
        Post::query()->count();
        $inner = Budgie::measure(fn () => Post::all());
    });

    expect($outer->queries)->toBe(2)->and($inner->queries)->toBe(1);
});

it('can run code without any budgets', function () {
    config()->set('budgie.defaults.routes', ['queries' => 0]);

    $result = Budgie::withoutBudgets(fn () => 'ran');

    expect($result)->toBe('ran')->and(Budgie::enabled())->toBeTrue();
});
