<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Tests\Fixtures\Http;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Usamamuneerchaudhary\Budgie\Attributes\Budgie;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Jobs\LoadPostsJob;
use Usamamuneerchaudhary\Budgie\Tests\Fixtures\Models\Post;

class TelemetryController
{
    /** Logs every row: one log entry per post. */
    #[Budgie(logs: 2)]
    public function chattyLogs(): array
    {
        Post::all()->each(fn (Post $post) => Log::info("Exported post {$post->id}"));

        return ['ok' => true];
    }

    /** Reports one exception per row from inside a catch block. */
    #[Budgie(exceptions: 0)]
    public function reportsInALoop(): array
    {
        Post::all()->each(function (Post $post): void {
            try {
                throw new RuntimeException("Could not sync post {$post->id}");
            } catch (RuntimeException $exception) {
                report($exception);
            }
        });

        return ['ok' => true];
    }

    /** A bit of everything a monitoring service records. */
    #[Budgie(events: 6)]
    public function busy(): array
    {
        Post::query()->count();                                    // 1 query
        Cache::put('budgie-test', 'value', 60);                    // 1 cache write
        Cache::get('budgie-test');                                 // 1 cache hit
        Cache::get('budgie-missing');                              // 1 cache miss
        Log::warning('Something worth knowing');                   // 1 log
        Mail::raw('Hello', fn ($message) => $message->to('a@b.test'));  // 1 mail
        LoadPostsJob::dispatch(eager: true)->onConnection('database');  // 1 queued job (+1 insert query)

        return ['ok' => true];
    }

    /** Within its log budget, but its exceptions are dontReport-ed. */
    #[Budgie(exceptions: 0)]
    public function reportsIgnoredExceptions(): array
    {
        report(new IgnoredException('not reported'));

        return ['ok' => true];
    }
}
