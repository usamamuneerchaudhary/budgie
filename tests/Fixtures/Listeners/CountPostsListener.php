<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Fixtures\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Usamamuneerchaudhary\Budgie\Attributes\Budgie;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Events\PostsImported;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

#[Budgie(queries: 1)] class CountPostsListener implements ShouldQueue
{
    public function handle(PostsImported $event): void
    {
        Post::query()->count();
        Post::query()->max('id');
    }
}
