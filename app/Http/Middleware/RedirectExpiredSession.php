<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Auth\ExpiredSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RedirectExpiredSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $status = $response->getStatusCode();

        if (! in_array($status, [401, 419], true) || ExpiredSession::wantsJson($request)) {
            return $response;
        }

        ExpiredSession::rememberIntended($request);

        return redirect()
            ->guest(ExpiredSession::loginUrl($request))
            ->with('status', 'Tu sesión expiró. Vuelve a iniciar sesión.');
    }
}
