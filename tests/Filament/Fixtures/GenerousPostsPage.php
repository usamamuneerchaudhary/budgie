<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Filament\Fixtures;

use Usamamuneerchaudhary\Budgie\Attributes\Budgie;

/** Its own attribute overrides the panel's pageBudget(). */
#[Budgie(queries: 50)]
class GenerousPostsPage extends PostsPage
{
    protected static ?string $slug = 'generous-posts-page';
}
