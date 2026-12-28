<?php

declare(strict_types=1);

namespace App\Support\Auth;

use Illuminate\Http\Request;

final class ExpiredSession
{
    public static function loginUrl(Request $request): string
    {
        if ($request->is('r', 'r/*')) {
            return route('resident-app.login');
        }

        return route('login');
    }

    public static function rememberIntended(Request $request): void
    {
        if ($request->isMethod('GET')) {
            return;
        }

        $previous = url()->previous();
        if (! is_string($previous) || $previous === '' || $previous === $request->fullUrl()) {
            return;
        }

        $host = parse_url($previous, PHP_URL_HOST);
        if (is_string($host) && $host !== '' && strcasecmp($host, $request->getHost()) !== 0) {
            return;
        }

        $request->session()->put('url.intended', $previous);
    }

    public static function wantsJson(Request $request): bool
    {
        return $request->expectsJson() || $request->ajax() || $request->is('session/ping', 'r/session/ping') || $request->is('api/*');
    }
}
