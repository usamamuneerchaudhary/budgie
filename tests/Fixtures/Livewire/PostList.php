<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire;

use Livewire\Component;
use Usamamuneerchaudhary\Budgie\Attributes\Budgie;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

#[Budgie(queries: 3, duplicates: 0)]
class PostList extends Component
{
    public bool $eager = true;

    /** @var list<string> */
    public array $authors = [];

    public function mount(bool $eager = true): void
    {
        $this->eager = $eager;
    }

    public function render(): string
    {
        $posts = $this->eager ? Post::with('author')->get() : Post::all();
        $this->authors = $posts->map(fn (Post $post): string => $post->author->name)->all();

        return <<<'HTML'
            <div>{{ count($authors) }} authors</div>
            HTML;
    }
}
