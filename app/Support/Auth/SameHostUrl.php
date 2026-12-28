<?php

declare(strict_types=1);

namespace App\Support\Auth;

final class SameHostUrl
{
    public static function resolve(?string $url, string $fallback): string
    {
        if ($url === null || $url === '') {
            return $fallback;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return $url;
        }

        $requestHost = strtolower((string) request()->getHost());
        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $candidate = strtolower($host);

        if ($candidate === $requestHost || ($appHost !== '' && $candidate === $appHost)) {
            return $url;
        }

        return $fallback;
    }
}
