<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http;

use Usamamuneerchaudhary\Budgie\Attributes\Budgie;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

class BaselineController
{
    /** No numbers: held to its recorded baseline. */
    #[Budgie]
    public function index(): array
    {
        return Post::all()->map(fn (Post $post): string => $post->author->name)->all();
    }

    /** No N+1 allowed, whatever the baseline says; queries held to the baseline. */
    #[Budgie(duplicates: 0)]
    public function strict(): array
    {
        return Post::all()->map(fn (Post $post): string => $post->author->name)->all();
    }
}
