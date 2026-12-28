<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\RevokedApiToken;
use App\Support\Company\CompanyServiceAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class IdentifyRevokedCompanyToken
{
    public const REACTIVATED = 'Su empresa fue reactivada. Inicie sesión de nuevo.';

    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();
        if (! is_string($plain) || $plain === '') {
            return $next($request);
        }

        $revoked = $this->findRevoked($plain);
        if ($revoked === null || $revoked->reason !== RevokedApiToken::REASON_COMPANY_SUSPENDED) {
            return $next($request);
        }

        $revoked->loadMissing('company');
        $stillCut = CompanyServiceAccess::isCut($revoked->company);

        return response()->json([
            'message' => $stillCut ? CompanyServiceAccess::DENIED : self::REACTIVATED,
            'reason' => RevokedApiToken::REASON_COMPANY_SUSPENDED,
        ], 401);
    }

    private function findRevoked(string $plain): ?RevokedApiToken
    {
        if (! str_contains($plain, '|')) {
            return RevokedApiToken::query()
                ->where('token_hash', hash('sha256', $plain))
                ->first();
        }

        [$id, $secret] = explode('|', $plain, 2);
        if ($id === '' || $secret === '' || ! ctype_digit($id)) {
            return null;
        }

        $revoked = RevokedApiToken::query()->where('token_id', (int) $id)->first();
        if ($revoked === null || ! hash_equals($revoked->token_hash, hash('sha256', $secret))) {
            return null;
        }

        return $revoked;
    }
}
