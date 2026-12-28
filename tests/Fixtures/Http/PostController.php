<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http;

use Illuminate\Support\Facades\Http;
use Usamamuneerchaudhary\Budgie\Attributes\Budgie;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

#[Budgie(queries: 20)]
class PostController
{
    /** Lazy loads every author: 1 + N queries. */
    #[Budgie(queries: 3, duplicates: 0)]
    public function lazy(): array
    {
        return Post::all()->map(fn (Post $post): string => $post->author->name)->all();
    }

    /** Eager loads authors: 2 queries. */
    #[Budgie(queries: 3, duplicates: 0)]
    public function eager(): array
    {
        return Post::with('author')->get()->map(fn (Post $post): string => $post->author->name)->all();
    }

    /** No method attribute: inherits queries: 20 from the class. */
    public function inherited(): array
    {
        return Post::all()->map(fn (Post $post): string => $post->author->name)->all();
    }

    #[Budgie(http: 1)]
    public function callsApis(): array
    {
        Http::get('https://example.test/one');
        Http::get('https://example.test/two');

        return ['ok' => true];
    }
}
