<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http;

use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

class UnbudgetedController
{
    public function __invoke(): array
    {
        return Post::all()->map(fn (Post $post): string => $post->author->name)->all();
    }
}
