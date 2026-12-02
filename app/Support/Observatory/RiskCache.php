<?php

declare(strict_types=1);

namespace App\Support\Observatory;

use Illuminate\Support\Facades\Cache;

/** Versión del cálculo de riesgo. Subirla invalida la caché de 20 segundos. */
final class RiskCache
{
    public static function version(int $companyId): int
    {
        return (int) Cache::get(self::key($companyId), 1);
    }

    public static function bump(int $companyId): void
    {
        if ($companyId < 1) {
            return;
        }

        Cache::forever(self::key($companyId), self::version($companyId) + 1);
    }

    private static function key(int $companyId): string
    {
        return 'obs-risk-version:'.$companyId;
    }
}
