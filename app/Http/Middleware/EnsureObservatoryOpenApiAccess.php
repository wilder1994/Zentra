<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Api\TouchApiIntegrationKeyUsage;
use App\Support\Observatory\ObservatoryDocsAccess;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/** OpenAPI: admin de plataforma o una API key con algún permiso del Observatorio. */
final class EnsureObservatoryOpenApiAccess
{
    public function __construct(private readonly TouchApiIntegrationKeyUsage $usage) {}

    public function handle(Request $request, Closure $next): Response
    {
        $sessionUser = $request->user();
        if (ObservatoryDocsAccess::allows($sessionUser instanceof User ? $sessionUser : null)) {
            return $next($request);
        }

        $plain = $request->bearerToken();
        $token = is_string($plain) && $plain !== '' ? PersonalAccessToken::findToken($plain) : null;
        if (! $token instanceof PersonalAccessToken || ! $token->is_integration) {
            return response()->json([
                'message' => 'El contrato OpenAPI requiere un admin de plataforma o una API key del Observatorio.',
            ], 401);
        }

        if ($token->expires_at !== null && $token->expires_at->isPast()) {
            return response()->json(['message' => 'La API key está vencida.'], 401);
        }

        $abilities = is_array($token->abilities) ? $token->abilities : [];
        $coversObservatory = collect($abilities)->contains(
            fn (mixed $ability): bool => is_string($ability) && str_starts_with($ability, 'observatory.'),
        );
        if (! $coversObservatory) {
            return response()->json([
                'message' => 'Esta API key no tiene permiso del Observatorio.',
                'code' => 'api_key_ability',
            ], 403);
        }

        $this->usage->touch($token);

        return $next($request);
    }
}
