<?php

declare(strict_types=1);

namespace App\Support\Company;

use App\Models\RevokedApiToken;
use App\Models\SecurityCompany;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

final class CompanyServiceAccess
{
    public const DENIED = 'Este usuario no tiene acceso al sistema. Comuníquese con el administrador.';

    public const BANNER = 'Servicio suspendido';

    public static function isCut(?SecurityCompany $company): bool
    {
        if ($company === null) {
            return false;
        }

        return ! $company->is_active || $company->archived_at !== null;
    }

    public static function mayBrowseWhileCut(User $user): bool
    {
        return $user->hasRole('company-admin') && $user->security_company_id !== null;
    }

    public static function allowsWebRequest(User $user, Request $request): bool
    {
        if (! self::mayBrowseWhileCut($user)) {
            return false;
        }

        if ($request->routeIs('logout')) {
            return true;
        }

        return $request->isMethod('GET') || $request->isMethod('HEAD') || $request->isMethod('OPTIONS');
    }

    public static function revokeOperationalTokens(int $companyId): void
    {
        User::query()
            ->where('security_company_id', $companyId)
            ->each(static function (User $user) use ($companyId): void {
                $user->tokens()
                    ->where('is_integration', false)
                    ->get()
                    ->each(static function (PersonalAccessToken $token) use ($user, $companyId): void {
                        RevokedApiToken::query()->updateOrCreate(
                            ['token_hash' => $token->token],
                            [
                                'token_id' => $token->id,
                                'user_id' => $user->id,
                                'security_company_id' => $companyId,
                                'reason' => RevokedApiToken::REASON_COMPANY_SUSPENDED,
                                'revoked_at' => now(),
                            ],
                        );
                    });

                $user->tokens()->where('is_integration', false)->delete();
            });
    }
}
