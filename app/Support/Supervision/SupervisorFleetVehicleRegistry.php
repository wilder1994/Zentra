<?php

declare(strict_types=1);

namespace App\Support\Supervision;

use App\Models\SupervisorFleetVehicle;

final class SupervisorFleetVehicleRegistry
{
    public static function stateKey(SupervisorFleetVehicle $vehicle): string
    {
        if ($vehicle->isArchived()) {
            return 'archived';
        }

        return self::filterKey($vehicle);
    }

    public static function filterKey(SupervisorFleetVehicle $vehicle): string
    {
        if (! ($vehicle->is_active ?? true)) {
            return 'inactive';
        }

        $status = $vehicle->getAttribute('document_status');
        if (! is_array($status)) {
            $status = SupervisorFleetDocumentStatus::forVehicle($vehicle);
        }
        if ((bool) ($status['blocked'] ?? false)) {
            return 'expired';
        }

        $missing = collect($status['items'] ?? [])->contains(
            fn (array $item): bool => ($item['state'] ?? '') === 'missing'
        );
        if ($missing) {
            return 'missing';
        }
        if ((bool) ($status['alert'] ?? false)) {
            return 'soon';
        }

        return 'ok';
    }

    public static function stateLabel(string $key): string
    {
        return match ($key) {
            'archived' => 'Archivado',
            'inactive' => 'Inactivo',
            'expired' => 'Documentos vencidos',
            'soon' => 'Por vencer',
            'missing' => 'Sin fecha',
            default => 'Al día',
        };
    }

    public static function rank(string $key): int
    {
        return match ($key) {
            'expired' => 10,
            'missing' => 20,
            'soon' => 25,
            'ok' => 30,
            'inactive' => 40,
            'archived' => 50,
            default => 35,
        };
    }
}
