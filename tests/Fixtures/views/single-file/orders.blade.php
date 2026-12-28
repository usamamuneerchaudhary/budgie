<?php

use Livewire\Component;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

new #[\Usamamuneerchaudhary\Budgie\Attributes\Budgie] class extends Component
{
    public int $count = 0;

    public function mount(): void
    {
        $this->count = Post::query()->count();
    }
};
?>

<div>{{ $count }} orders</div>
