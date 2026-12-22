<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel;

use Illuminate\Http\Request;

final class LocalRedirect
{
    public static function sanitize(mixed $url, Request $request, string $fallback = '/'): string
    {
        if (! is_string($url) || $url === '') {
            return $fallback;
        }

        if (self::isSafeRelative($url) || self::isSameOrigin($url, $request)) {
            return $url;
        }

        return $fallback;
    }

    public static function isSafeRelative(string $url): bool
    {
        if ($url === '' || $url[0] !== '/') {
            return false;
        }

        if (str_starts_with($url, '//') || str_starts_with($url, '/\\')) {
            return false;
        }

        return ! str_contains($url, '\\') && ! preg_match('/[\x00-\x1f\x7f]/', $url);
    }

    public static function isSameOrigin(string $url, Request $request): bool
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $scheme = strtolower((string) $parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        if (strcasecmp((string) $parts['host'], $request->getHost()) !== 0) {
            return false;
        }

        $urlPort = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        return $urlPort === $request->getPort();
    }
}
