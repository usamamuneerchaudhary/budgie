<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Support;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * Makes a URL safe to log, store and show in a panel. Reset links, signed URLs
 * and magic logins carry their secret in the query string or the path.
 */
final class SafeUrl
{
    private const SENSITIVE_PARAMETERS = '/token|secret|signature|hash|password|otp|code|key/i';

    /** Long runs of letters and digits: random tokens and hashes, not slugs or UUIDs. */
    private const TOKEN_SEGMENT = '/^(?:[A-Za-z0-9]{32,}|(?=[^\/]*[A-Z])(?=[^\/]*\d)[\w\-.=]{40,})$/';

    /**
     * The URL of a request, with secrets in its route parameters masked.
     */
    public static function fromRequest(Request $request): string
    {
        $route = $request->route();

        return self::of($request->url(), $route instanceof Route && $route->hasParameters() ? $route->originalParameters() : []);
    }

    /**
     * Drop the query string, fragment and credentials from a URL and mask the
     * path segments that hold a secret.
     *
     * @param  array<string, mixed>  $parameters  route parameter name => raw value
     */
    public static function of(string $url, array $parameters = []): string
    {
        $url = (string) preg_replace('/[?#].*$/s', '', $url);
        $url = (string) preg_replace('#^([a-z][a-z0-9+.\-]*://)[^/@]*@#i', '$1', $url);

        $masks = [];

        foreach ($parameters as $name => $value) {
            if (is_scalar($value) && preg_match(self::SENSITIVE_PARAMETERS, $name)) {
                $masks[(string) $value] = '{'.$name.'}';
            }
        }

        $segments = array_map(static fn (string $segment): string => $masks[rawurldecode($segment)]
            ?? (preg_match(self::TOKEN_SEGMENT, $segment) ? '{redacted}' : $segment), explode('/', $url));

        return implode('/', $segments);
    }
}
