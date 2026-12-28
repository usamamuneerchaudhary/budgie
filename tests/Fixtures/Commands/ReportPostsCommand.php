<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Fixtures\Commands;

use Illuminate\Console\Command;
use Usamamuneerchaudhary\Budgie\Attributes\Budgie;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

class ReportPostsCommand extends Command
{
    protected $signature = 'posts:report {--eager}';

    #[Budgie(queries: 2)]
    public function handle(): int
    {
        $posts = $this->option('eager') ? Post::with('author')->get() : Post::all();

        $posts->each(fn (Post $post) => $this->line($post->author->name));

        return self::SUCCESS;
    }
}
