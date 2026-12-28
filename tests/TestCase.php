<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Usamamuneerchaudhary\Budgie\BudgieServiceProvider;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Author;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            LivewireServiceProvider::class,
            BudgieServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('logging.default', 'null');
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('authors', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id');
            $table->string('title');
        });

        (include __DIR__.'/../database/migrations/create_budgie_breaches_table.php.stub')->up();
    }

    /**
     * Five posts, each by a different author: a lazy-loading loop over them is a classic N+1.
     */
    protected function seedPosts(int $count = 5): void
    {
        foreach (range(1, $count) as $i) {
            $author = Author::query()->create(['name' => "Author {$i}"]);
            Post::query()->create(['author_id' => $author->id, 'title' => "Post {$i}"]);
        }
    }
}
