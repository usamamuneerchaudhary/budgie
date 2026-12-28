<?php

use Livewire\Component;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

new #[\Usamamuneerchaudhary\Budgie\Attributes\Budgie(duplicates: 0)] class extends Component
{
    public bool $inClass = false;

    public function mount(): void
    {
        if ($this->inClass) {
            Post::all()->each(fn (Post $post) => $post->author);
        }
    }

    public function with(): array
    {
        return ['posts' => $this->inClass ? [] : Post::all()];
    }
};
?>

<div>
    @foreach ($posts as $post)
        <p>{{ $post->title }}</p>
        <p>{{ $post->author->name }}</p>
    @endforeach
</div>
