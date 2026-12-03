<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Observatory\ObservatoryDocsAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureObservatoryDocsPage
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return redirect()->route('login');
        }

        abort_unless(ObservatoryDocsAccess::allows($user), 403, 'Acceso restringido a la documentación del Observatorio.');

        return $next($request);
    }
}
