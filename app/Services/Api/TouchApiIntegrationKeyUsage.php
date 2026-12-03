<?php

declare(strict_types=1);

namespace App\Services\Api;

use App\Models\ApiIntegrationKey;
use Laravel\Sanctum\PersonalAccessToken;

final class TouchApiIntegrationKeyUsage
{
    public function touch(PersonalAccessToken $token): void
    {
        if (! $token->is_integration) {
            return;
        }

        ApiIntegrationKey::query()
            ->where('personal_access_token_id', $token->getKey())
            ->whereNull('revoked_at')
            ->update(['last_used_at' => now()]);
    }
}
