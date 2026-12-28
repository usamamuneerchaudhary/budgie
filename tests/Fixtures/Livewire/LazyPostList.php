<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire;

/** Inherits #[Budgie(queries: 3, duplicates: 0)] from PostList, but lazy loads. */
class LazyPostList extends PostList
{
    public bool $eager = false;

    public function mount(bool $eager = false): void
    {
        $this->eager = $eager;
    }
}
