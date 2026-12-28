<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Usamamuneerchaudhary\Budgie\Exceptions\ScalingException;
use Usamamuneerchaudhary\Budgie\Facades\Budgie;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\PostController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire\PostActions;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Author;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

function seedPosts(int $count): void
{
    foreach (range(1, $count) as $i) {
        $author = Author::query()->create(['name' => "Author {$i}"]);
        Post::query()->create(['author_id' => $author->id, 'title' => "Post {$i}"]);
    }
}

beforeEach(function () {
    Route::get('/posts/lazy', [PostController::class, 'lazy']);
    Route::get('/posts/eager', [PostController::class, 'eager']);
});

it('fails when queries grow with the data', function () {
    Budgie::assertScales(
        seed: fn (int $size) => seedPosts($size),
        run: fn () => Post::all()->each(fn (Post $post) => $post->author),
        target: 'post listing',
    );
})->throws(ScalingException::class, 'Budgie: [post listing] runs more queries as the data grows (likely N+1)');

it('explains how the query count grew and which query repeated', function () {
    try {
        Budgie::assertScales(
            seed: fn (int $size) => seedPosts($size),
            run: fn () => Post::all()->each(fn (Post $post) => $post->author),
            sizes: [3, 10],
        );
    } catch (ScalingException $exception) {
        expect($exception->getMessage())
            ->toContain('size 3: 4 queries')
            ->toContain('size 10: 11 queries (+7)')
            ->toContain('Most repeated at size 10: select * from "authors"')
            ->toContain('(ran 10 times)')
            ->and(array_keys($exception->reports))->toBe([3, 10]);

        return;
    }

    $this->fail('Expected a ScalingException.');
});

it('passes when the query count stays flat', function () {
    $reports = Budgie::assertScales(
        seed: fn (int $size) => seedPosts($size),
        run: fn () => Post::with('author')->get(),
    );

    expect(array_keys($reports))->toBe([5, 25])
        ->and($reports[5]->queries)->toBe(2)
        ->and($reports[25]->queries)->toBe(2);
});

it('checks HTTP routes, ignoring their own budgets while it measures', function () {
    Budgie::assertScales(
        seed: fn (int $size) => seedPosts($size),
        run: fn () => $this->get('/posts/eager')->assertOk(),
    );

    expect(fn () => Budgie::assertScales(
        seed: fn (int $size) => seedPosts($size),
        run: fn () => $this->get('/posts/lazy'),
    ))->toThrow(ScalingException::class);
});

it('checks Livewire actions', function () {
    Budgie::assertScales(
        seed: fn (int $size) => seedPosts($size),
        run: fn () => Livewire::test(PostActions::class)->call('loadAnything'),
    );
})->throws(ScalingException::class);

it('rolls back the data it seeds', function () {
    seedPosts(2);

    Budgie::assertScales(
        seed: fn (int $size) => seedPosts($size),
        run: fn () => Post::with('author')->get(),
    );

    expect(Post::query()->count())->toBe(2);
});

it('allows a little growth with a tolerance', function () {
    $run = fn () => Post::query()->count() > 10 ? [Post::query()->get(), Author::query()->get()] : Post::query()->get();

    expect(fn () => Budgie::assertScales(fn (int $size) => seedPosts($size), $run))->toThrow(ScalingException::class);

    Budgie::assertScales(fn (int $size) => seedPosts($size), $run, tolerance: 2);
});

it('needs at least two ascending sizes', function (array $sizes) {
    Budgie::assertScales(fn () => null, fn () => null, $sizes);
})->with([
    'one size' => [[5]],
    'descending' => [[25, 5]],
    'duplicate' => [[5, 5]],
    'zero' => [[0, 5]],
])->throws(InvalidArgumentException::class);
