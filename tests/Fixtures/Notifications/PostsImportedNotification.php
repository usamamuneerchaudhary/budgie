<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Fixtures\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Usamamuneerchaudhary\Budgie\Attributes\Budgie;

#[Budgie(queries: 1)]
class PostsImportedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return list<class-string>
     */
    public function via(object $notifiable): array
    {
        return [CountingChannel::class];
    }
}
