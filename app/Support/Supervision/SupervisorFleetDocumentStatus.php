<?php

declare(strict_types=1);

namespace App\Support\Supervision;

use App\Enums\SupervisorFleetDocumentKind;
use App\Models\SupervisorFleetVehicle;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class SupervisorFleetDocumentStatus
{
    public const WARN_DAYS = 30;

    /**
     * @return array{
     *     blocked: bool,
     *     alert: bool,
     *     message: string|null,
     *     items: list<array{kind: string, label: string, expires_at: string|null, state: string, days: int|null}>
     * }
     */
    public static function forVehicle(SupervisorFleetVehicle $vehicle, ?CarbonInterface $today = null): array
    {
        $today = CarbonImmutable::parse($today ?? now())->startOfDay();
        $items = [];
        $expired = [];
        $soon = [];

        foreach (SupervisorFleetDocumentKind::cases() as $kind) {
            $date = $vehicle->{$kind->dateColumn()};
            $state = 'missing';
            $days = null;
            if ($date !== null) {
                $expires = CarbonImmutable::parse($date)->startOfDay();
                $days = (int) $today->diffInDays($expires, false);
                if ($days < 0) {
                    $state = 'expired';
                    $expired[] = $kind->label().' vencido el '.$expires->format('d/m/Y');
                } elseif ($days <= self::WARN_DAYS) {
                    $state = 'due_soon';
                    $soon[] = $kind->label().' vence el '.$expires->format('d/m/Y');
                } else {
                    $state = 'ok';
                }
            }

            $items[] = [
                'kind' => $kind->value,
                'label' => $kind->label(),
                'expires_at' => $date?->toDateString(),
                'state' => $state,
                'days' => $days,
            ];
        }

        $blocked = $expired !== [];
        $alert = $soon !== [];
        $message = null;
        if ($blocked) {
            $message = 'Los documentos de este vehículo están vencidos ('.implode('; ', $expired).'). Actualice la fecha o comuníquese con el administrador.';
        } elseif ($alert) {
            $message = 'Atención: '.implode('; ', $soon).'.';
        }

        return [
            'blocked' => $blocked,
            'alert' => $alert,
            'message' => $message,
            'items' => $items,
        ];
    }
}
