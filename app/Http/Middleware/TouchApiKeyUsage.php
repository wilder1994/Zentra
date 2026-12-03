<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Api\TouchApiIntegrationKeyUsage;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/** Anota el último uso de una API key. Revocar no borra esa fecha. */
final class TouchApiKeyUsage
{
    public function __construct(private readonly TouchApiIntegrationKeyUsage $usage) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $this->usage->touch($token);
        }

        return $next($request);
    }
}
