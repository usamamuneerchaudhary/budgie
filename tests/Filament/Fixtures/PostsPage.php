<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Filament\Fixtures;

use Filament\Pages\Page;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

/** No attribute: picks up the panel's pageBudget(). */
class PostsPage extends Page
{
    protected static ?string $slug = 'posts-page';

    protected string $view = 'filament.posts-page';

    public int $count = 0;

    public function mount(): void
    {
        $this->count = Post::all()->each(fn (Post $post) => $post->author)->count();
    }
}
