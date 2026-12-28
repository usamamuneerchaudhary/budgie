<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Usamamuneerchaudhary\Budgie\Events\BudgetExceeded;
use Usamamuneerchaudhary\Budgie\Models\Breach;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\PostController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire\LazyPostList;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Livewire\PostList;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

beforeEach(function () {
    config()->set('budgie.store.enabled', true);
    config()->set('budgie.throw', false);
});

function runInProduction(): void
{
    app()->detectEnvironment(fn (): string => 'production');
}

it('finishes the request when a breach listener throws, and still stores the breach', function () {
    $this->seedPosts(5);
    Route::get('/posts/lazy', [PostController::class, 'lazy']);
    Event::listen(BudgetExceeded::class, fn () => throw new RuntimeException('Slack is down'));

    $this->get('/posts/lazy')->assertOk();

    expect(Breach::query()->count())->toBe(1);
});

it('finishes the request when the log channel is broken', function () {
    $this->seedPosts(5);
    Route::get('/posts/lazy', [PostController::class, 'lazy']);
    Log::shouldReceive('channel')->andThrow(new RuntimeException('Disk full'));

    $this->get('/posts/lazy')->assertOk();

    expect(Breach::query()->count())->toBe(1);
});

it('reports a repeated breach once per throttle window', function () {
    $this->freezeTime();
    runInProduction();
    $this->seedPosts(5);
    Route::get('/posts/lazy', [PostController::class, 'lazy']);
    Route::get('/posts/other', [PostController::class, 'lazy']);

    foreach (range(1, 3) as $ignored) {
        $this->get('/posts/lazy')->assertOk();
    }

    expect(Breach::query()->count())->toBe(1);

    $this->get('/posts/other');

    expect(Breach::query()->count())->toBe(2);

    $this->travel(61)->seconds();
    $this->get('/posts/lazy');

    expect(Breach::query()->count())->toBe(3);
});

it('reports every breach when the throttle is off', function () {
    config()->set('budgie.throttle', 0);
    runInProduction();
    $this->seedPosts(5);
    Route::get('/posts/lazy', [PostController::class, 'lazy']);

    $this->get('/posts/lazy');
    $this->get('/posts/lazy');

    expect(Breach::query()->count())->toBe(2);
});

it('does not count the queries of the database cache and session drivers', function () {
    Schema::create('cache', function (Blueprint $table): void {
        $table->string('key')->primary();
        $table->mediumText('value');
        $table->integer('expiration');
    });
    Schema::create('sessions', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->foreignId('user_id')->nullable();
        $table->string('ip_address', 45)->nullable();
        $table->text('user_agent')->nullable();
        $table->longText('payload');
        $table->integer('last_activity');
    });
    config()->set('cache.stores.database', ['driver' => 'database', 'table' => 'cache']);
    config()->set('cache.default', 'database');
    config()->set('session.driver', 'database');
    config()->set('budgie.throw', true);

    Route::middleware(StartSession::class)->get('/cached', function (): int {
        Cache::get('one');
        Cache::get('two');

        return Post::query()->count();
    })->budgie(queries: 1, duplicates: 0);

    $this->get('/cached')->assertOk();

    config()->set('budgie.throw', false);
    config()->set('budgie.ignore_framework_queries', false);
    $this->get('/cached')->assertOk();

    expect(Breach::query()->sole()->queries)->toBeGreaterThan(2);
});

it('never stores or logs secrets from the url', function () {
    Route::get('/reset/{token}', fn (): int => Post::query()->count())->budgie(queries: 0);
    $logged = [];
    Event::listen(BudgetExceeded::class, function (BudgetExceeded $event) use (&$logged): void {
        $logged[] = $event->report->toArray()['context']['url'];
    });

    $this->get('/reset/hunter2?signature=s3cret')->assertOk();

    $breach = Breach::query()->sole();

    expect($breach->url)->toEndWith('/reset/{token}')
        ->and(json_encode($breach->getAttributes()))->not->toContain('hunter2')->not->toContain('s3cret')
        ->and($logged)->toBe([$breach->url]);
});

it('records the page a Livewire update came from, without its secrets', function () {
    $this->seedPosts(5);

    $page = Livewire::test(PostList::class);

    $this->withHeaders(['X-Livewire' => 'true', 'Referer' => 'http://localhost/invite?token=hunter2'])
        ->postJson(Livewire::getUpdateUri(), ['components' => [
            ['snapshot' => json_encode($page->snapshot), 'updates' => ['eager' => false], 'calls' => []],
        ]])
        ->assertOk();

    expect(Breach::query()->sole()->url)->toBe('http://localhost/invite');
});

it('records the page that was opened, not the one that linked to it', function () {
    $this->seedPosts(5);
    config()->set('livewire.component_layout', 'components.layouts.app');
    app('view')->addLocation(__DIR__.'/../Fixtures/views');
    Route::get('/posts/lazy', LazyPostList::class);

    $this->withHeader('Referer', 'http://localhost/login')->get('/posts/lazy')->assertOk();

    expect(Breach::query()->sole()->url)->toBe('http://localhost/posts/lazy');
});

it('keeps breaches when pruning is switched off', function (?int $days, int $prunable) {
    config()->set('budgie.store.prune_after_days', $days);
    Breach::query()->create([
        'kind' => 'route', 'target' => 'GET /', 'budget' => [], 'violations' => [],
        'environment' => 'testing', 'created_at' => now()->subDays(30),
    ]);

    expect((new Breach)->prunable()->count())->toBe($prunable);
})->with(['null' => [null, 0], 'zero' => [0, 0], 'two weeks' => [14, 1]]);
