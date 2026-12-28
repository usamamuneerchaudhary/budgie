<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire;

use Livewire\Component;
use Usamamuneerchaudhary\Budgie\Attributes\Budgie;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

class PostActions extends Component
{
    public int $count = 0;

    #[Budgie(queries: 2, duplicates: 0)]
    public function loadLazily(): void
    {
        $this->count = Post::all()->each(fn (Post $post) => $post->author->name)->count();
    }

    #[Budgie(queries: 2, duplicates: 0)]
    public function loadEagerly(): void
    {
        $this->count = Post::with('author')->get()->each(fn (Post $post) => $post->author->name)->count();
    }

    /** No budget at all. */
    public function loadAnything(): void
    {
        $this->count = Post::all()->each(fn (Post $post) => $post->author->name)->count();
    }

    public function render(): string
    {
        return <<<'HTML'
            <div>{{ $count }}</div>
            HTML;
    }
}
