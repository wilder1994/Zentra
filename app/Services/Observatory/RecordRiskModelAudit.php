<?php

declare(strict_types=1);

namespace App\Services\Observatory;

use App\Models\RiskModelAuditLog;
use Illuminate\Support\Facades\Auth;

/** Un registro por guardado, solo cuando el estado cambia. */
final class RecordRiskModelAudit
{
    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function write(int $companyId, string $scope, string $targetKey, ?array $old, ?array $new): void
    {
        $before = $this->normalize($old);
        $after = $this->normalize($new);
        if ($before === $after) {
            return;
        }

        RiskModelAuditLog::query()->create([
            'security_company_id' => $companyId,
            'user_id' => Auth::id(),
            'scope' => $scope,
            'target_key' => $targetKey,
            'old_values' => $before,
            'new_values' => $after,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>
     */
    private function normalize(?array $values): array
    {
        if ($values === null || $values === []) {
            return [];
        }

        ksort($values);

        return $values;
    }
};
