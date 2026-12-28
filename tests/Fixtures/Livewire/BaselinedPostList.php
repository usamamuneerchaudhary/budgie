<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire;

use Livewire\Component;
use Usamamuneerchaudhary\Budgie\Attributes\Budgie;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

#[Budgie]
class BaselinedPostList extends Component
{
    public int $count = 0;

    public function render(): string
    {
        $this->count = Post::all()->each(fn (Post $post) => $post->author)->count();

        return <<<'HTML'
            <div>{{ $count }}</div>
            HTML;
    }
}
