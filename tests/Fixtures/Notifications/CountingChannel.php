<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Fixtures\Notifications;

use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

class CountingChannel
{
    public function send(object $notifiable, PostsImportedNotification $notification): void
    {
        Post::query()->count();
        Post::query()->max('id');
    }
}
