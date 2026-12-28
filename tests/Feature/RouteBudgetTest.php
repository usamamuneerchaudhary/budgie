<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Usamamuneerchaudhary\Budgie\BudgieManager;
use Usamamuneerchaudhary\Budgie\Events\BudgetExceeded;
use Usamamuneerchaudhary\Budgie\Exceptions\BudgetExceededException;
use Usamamuneerchaudhary\Budgie\Models\Breach;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\PostController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http\UnbudgetedController;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

beforeEach(function () {
    $this->seedPosts(5);

    Route::get('/posts/lazy', [PostController::class, 'lazy']);
    Route::get('/posts/eager', [PostController::class, 'eager']);
    Route::get('/posts/inherited', [PostController::class, 'inherited']);
    Route::get('/posts/apis', [PostController::class, 'callsApis']);
    Route::get('/posts/unbudgeted', UnbudgetedController::class);
    Route::get('/posts/closure', fn () => Post::all()->map(fn (Post $post) => $post->author->name))->budgie(queries: 2);
});

it('fails the test when a controller action goes over its budget', function () {
    $this->get('/posts/lazy');
})->throws(BudgetExceededException::class, 'GET /posts/lazy (PostController@lazy)');

it('names the N+1 query in the failure', function () {
    try {
        $this->get('/posts/lazy');
    } catch (BudgetExceededException $exception) {
        expect($exception->getMessage())
            ->toContain('queries: 6 / 3 (+3)')
            ->toContain('duplicates: 4 / 0 (+4)')
            ->toContain('ran 5 times (likely N+1)')
            ->and($exception->report->queries)->toBe(6);

        return;
    }

    $this->fail('Expected a BudgetExceededException.');
});

it('lets a request through when it stays within budget', function () {
    $this->get('/posts/eager')->assertOk()->assertJsonCount(5);
});

it('inherits the class budget when the method has none', function () {
    $this->get('/posts/inherited')->assertOk();
});

it('enforces budgets set with the route macro', function () {
    $this->get('/posts/closure');
})->throws(BudgetExceededException::class, 'GET /posts/closure (Closure)');

it('ignores routes without any budget', function () {
    $this->get('/posts/unbudgeted')->assertOk();
});

it('applies config defaults to routes without an attribute', function () {
    config()->set('budgie.defaults.routes', ['queries' => 4]);

    $this->get('/posts/unbudgeted');
})->throws(BudgetExceededException::class, 'queries: 6 / 4');

it('skips excluded routes for config defaults', function () {
    config()->set('budgie.defaults.routes', ['queries' => 1]);
    config()->set('budgie.except.routes', ['posts/unbudgeted']);

    $this->get('/posts/unbudgeted')->assertOk();
});

it('counts outgoing HTTP client requests', function () {
    Http::fake();

    $this->get('/posts/apis');
})->throws(BudgetExceededException::class, 'http: 2 / 1 (+1)');

it('logs, stores and dispatches an event instead of throwing outside tests', function () {
    config()->set('budgie.throw', false);
    config()->set('budgie.store.enabled', true);
    Event::fake([BudgetExceeded::class]);

    $this->get('/posts/lazy')->assertOk();

    Event::assertDispatched(BudgetExceeded::class, fn (BudgetExceeded $event) => $event->report->queries === 6);

    $breach = Breach::query()->sole();

    expect($breach->target)->toBe('GET /posts/lazy (PostController@lazy)')
        ->and($breach->kind)->toBe('route')
        ->and($breach->queries)->toBe(6)
        ->and($breach->duplicates)->toBe(4)
        ->and($breach->metricsOver())->toBe('queries, duplicates')
        ->and($breach->url)->toEndWith('/posts/lazy')
        ->and($breach->environment)->toBe('testing');
});

it('does not count its own bookkeeping queries', function () {
    config()->set('budgie.throw', false);
    config()->set('budgie.store.enabled', true);

    $this->get('/posts/lazy');
    $this->get('/posts/lazy');

    expect(Breach::query()->pluck('queries')->all())->toBe([6, 6]);
});

it('can be switched off', function () {
    config()->set('budgie.enabled', false);
    app(BudgieManager::class)->disable();

    $this->get('/posts/lazy')->assertOk();
});

it('samples scopes outside of tests', function () {
    app()->detectEnvironment(fn () => 'production');
    config()->set('budgie.sample_rate', 0.0);
    config()->set('budgie.throw', true);

    $this->get('/posts/lazy')->assertOk();
});
