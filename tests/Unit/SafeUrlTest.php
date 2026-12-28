<?php

declare(strict_types=1);

use Usamamuneerchaudhary\Budgie\Support\SafeUrl;

it('removes secrets from a url', function (string $url, array $parameters, string $safe) {
    expect(SafeUrl::of($url, $parameters))->toBe($safe);
})->with([
    'query string' => ['https://app.test/reset?token=abc&email=a@b.test', [], 'https://app.test/reset'],
    'fragment' => ['https://app.test/callback#access_token=abc', [], 'https://app.test/callback'],
    'credentials' => ['https://user:pass@app.test/feed', [], 'https://app.test/feed'],
    'named route parameter' => ['https://app.test/reset/abc123', ['token' => 'abc123'], 'https://app.test/reset/{token}'],
    'random token in the path' => ['https://app.test/reset/'.str_repeat('a1B2', 10), [], 'https://app.test/reset/{redacted}'],
]);

it('keeps the parts that identify the page', function (string $url, array $parameters) {
    expect(SafeUrl::of($url, $parameters))->toBe($url);
})->with([
    'id' => ['https://app.test/orders/1024', ['order' => '1024']],
    'uuid' => ['https://app.test/orders/0190b6a4-7e1c-7c7e-9d0a-2f1b3c4d5e6f', ['order' => '0190b6a4-7e1c-7c7e-9d0a-2f1b3c4d5e6f']],
    'long slug' => ['https://app.test/blog/how-we-made-the-orders-page-ten-times-faster-in-2026', []],
]);
