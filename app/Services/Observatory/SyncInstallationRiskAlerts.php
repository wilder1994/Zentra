<?php

declare(strict_types=1);

namespace App\Services\Observatory;

use App\Models\Installation;
use App\Models\InstallationRiskAlert;
use App\Models\RiskModelParameter;
use Illuminate\Support\Collection;

/**
 * La primera vez, si la banda ya es ALTO o CRÍTICO, se abre una alerta.
 * Con el interruptor apagado solo se actualiza la banda observada, sin aviso retroactivo.
 */
final class SyncInstallationRiskAlerts
{
    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function sync(int $companyId, array $rows, string $source): void
    {
        if ($rows === []) {
            return;
        }

        $enabled = RiskModelParameter::forCompany($companyId)->alertsEnabled();
        $ids = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $rows);
        $sites = Installation::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $ids)
            ->get(['id', 'last_risk_band'])
            ->keyBy(fn (Installation $site): int => (int) $site->id);

        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $site = $sites->get($id);
            if (! $site instanceof Installation) {
                continue;
            }

            $current = (string) ($row['band'] ?? 'BAJO');
            $previous = $site->last_risk_band !== null ? (string) $site->last_risk_band : null;
            if ($previous === $current) {
                continue;
            }

            if ($enabled && $this->shouldAlert($previous, $current)) {
                InstallationRiskAlert::query()->create([
                    'security_company_id' => $companyId,
                    'installation_id' => $id,
                    'previous_band' => $previous,
                    'new_band' => $current,
                    'r_final' => round((float) ($row['r_final'] ?? 0), 1),
                    'trigger_source' => $source,
                    'created_at' => now(),
                ]);
            }

            Installation::query()->withoutGlobalScopes()->whereKey($id)->update([
                'last_risk_band' => $current,
            ]);
            $site->last_risk_band = $current;
        }
    }

    /**
     * @param  list<int>  $installationIds
     * @return Collection<int, InstallationRiskAlert>
     */
    public function pending(int $companyId, array $installationIds): Collection
    {
        if ($installationIds === []) {
            return collect();
        }

        return InstallationRiskAlert::query()
            ->where('security_company_id', $companyId)
            ->whereNull('acknowledged_at')
            ->whereIn('installation_id', $installationIds)
            ->with('installation:id,name')
            ->latest('id')
            ->limit(20)
            ->get();
    }

    private function shouldAlert(?string $previous, string $current): bool
    {
        if (! in_array($current, ['ALTO', 'CRITICO'], true)) {
            return false;
        }

        if ($previous === null) {
            return true;
        }

        return $this->rank($current) > $this->rank($previous);
    }

    private function rank(string $band): int
    {
        return match ($band) {
            'INFERIOR' => 0,
            'BAJO' => 1,
            'MEDIO' => 2,
            'ALTO' => 3,
            'CRITICO' => 4,
            default => 1,
        };
    }
};
