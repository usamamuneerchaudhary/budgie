<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\WithConsoleEvents;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Usamamuneerchaudhary\Budgie\Exceptions\BudgetExceededException;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Commands\ReportPostsCommand;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Events\PostsImported;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Jobs\LoadPostsJob;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Listeners\CountPostsListener;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Notifications\CountingChannel;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Notifications\PostsImportedNotification;

// Laravel only fires command events in tests when this trait is used.
uses(WithConsoleEvents::class);

beforeEach(function () {
    $this->seedPosts(4);
    $this->app->make(Kernel::class)->registerCommand($this->app->make(ReportPostsCommand::class));
});

it('enforces budgets on queued jobs', function () {
    LoadPostsJob::dispatch(eager: false);
})->throws(BudgetExceededException::class, 'Job ['.LoadPostsJob::class.'] went over budget');

it('lets jobs within budget run', function () {
    LoadPostsJob::dispatch(eager: true);

    expect(true)->toBeTrue();
});

it('enforces budgets on artisan commands', function () {
    $this->artisan('posts:report');
})->throws(BudgetExceededException::class, 'Command [posts:report] went over budget');

it('lets commands within budget run', function () {
    $this->artisan('posts:report', ['--eager' => true])->assertSuccessful();
});

it('enforces budgets on queued listeners', function () {
    Event::listen(PostsImported::class, CountPostsListener::class);

    event(new PostsImported);
})->throws(BudgetExceededException::class, 'Job ['.CountPostsListener::class.'] went over budget');

it('enforces budgets on queued notifications', function () {
    Notification::route(CountingChannel::class, 'anyone')->notify(new PostsImportedNotification);
})->throws(BudgetExceededException::class, 'Job ['.PostsImportedNotification::class.'] went over budget');
