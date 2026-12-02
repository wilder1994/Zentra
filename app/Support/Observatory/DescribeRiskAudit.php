<?php

declare(strict_types=1);

namespace App\Support\Observatory;

use App\Models\RiskModelAuditLog;

/** Traduce un registro de auditoría a frases de la pantalla, sin claves internas. */
final class DescribeRiskAudit
{
    /** @var array<string, string> */
    private const LABELS = [
        'alpha_percent' => 'Peso de la comuna (α)',
        'gamma_percent' => 'Cruce (γ)',
        'half_life_days' => 'Vida media (días)',
        'report_points_for_full' => 'Escala K',
        'threshold_low' => 'Umbral bajo',
        'threshold_medium' => 'Umbral medio',
        'threshold_high' => 'Umbral alto',
        'threshold_critical' => 'Umbral crítico',
        'closed_report_factor' => 'Factor del folio cerrado',
        'last_reviewed_on' => 'Última revisión',
        'next_review_on' => 'Próxima revisión',
        'treatment_inferior' => 'Protocolo de la banda inferior',
        'treatment_low' => 'Protocolo de la banda baja',
        'treatment_medium' => 'Protocolo de la banda media',
        'treatment_high' => 'Protocolo de la banda alta',
        'treatment_critical' => 'Protocolo de la banda crítica',
        'alerts_enabled' => 'Alertas',
        'name' => 'Nombre',
        'impacto' => 'Impacto',
        'probabilidad' => 'Probabilidad',
        'urgencia' => 'Urgencia',
        'is_active' => 'Activo',
        'color_low' => 'Color de la banda baja',
        'color_medium' => 'Color de la banda media',
        'color_high' => 'Color de la banda alta',
        'color_critical' => 'Color de la banda crítica',
        'color' => 'Color',
    ];

    /** @var list<string> */
    private const COLORS = ['color_low', 'color_medium', 'color_high', 'color_critical', 'color'];

    /**
     * @param  array<string, string>  $places  código de comuna o vereda => nombre
     * @param  array<int, string>  $crimes  id del delito => nombre
     * @return list<array{kind: string, text: string, from?: string, to?: string}>
     */
    public function lines(RiskModelAuditLog $audit, array $places = [], array $crimes = []): array
    {
        if ($audit->scope === 'crime_figures') {
            return $this->figures($audit, $places, $crimes);
        }

        $old = $audit->old_values ?? [];
        $new = $audit->new_values ?? [];
        if ($old === [] && $new !== []) {
            return $this->created($audit->scope, $new);
        }
        if ($new === [] && $old !== []) {
            return [$this->text($this->removed($audit->scope, $old))];
        }

        $subject = $this->subject($audit->scope, $new['name'] ?? $old['name'] ?? null);
        $lines = [];
        foreach ($audit->changes() as $key => $change) {
            $line = $this->field($key, $change[0], $change[1]);
            if ($line !== null) {
                $lines[] = $line;
            }
        }
        if ($subject !== null && $lines !== []) {
            array_unshift($lines, $this->text($subject));
        }

        return $lines;
    }

    /**
     * @param  array<string, string>  $places
     * @param  array<int, string>  $crimes
     * @return list<array{kind: string, text: string}>
     */
    private function figures(RiskModelAuditLog $audit, array $places, array $crimes): array
    {
        $year = 'el año';
        if (preg_match('/^figures:(\d{4})$/', (string) $audit->target_key, $match) === 1) {
            $year = $match[1];
        }

        $lines = [];
        foreach ($audit->changes() as $key => $change) {
            [$code, $typeId] = array_pad(explode(':', (string) $key, 2), 2, '');
            $place = $places[$code] ?? 'una zona que ya no está en el mapa';
            $crime = $crimes[(int) $typeId] ?? 'un delito que ya no está en el catálogo';
            $lines[] = $this->text($place.', '.$crime.', '.$year.': '.$this->plain($change[0]).' → '.$this->plain($change[1]));
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<array{kind: string, text: string, from?: string, to?: string}>
     */
    private function created(string $scope, array $values): array
    {
        $name = is_scalar($values['name'] ?? null) ? (string) $values['name'] : '';
        $noun = $scope === 'report_catalog' ? 'reporte' : 'delito';
        $lines = [$this->text('Se creó el '.$noun.($name !== '' ? ' '.$name : '').'.')];
        foreach ($values as $key => $value) {
            if ($key === 'name') {
                continue;
            }
            $line = $this->field((string) $key, null, $value);
            if ($line !== null) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /** @param  array<string, mixed>  $values */
    private function removed(string $scope, array $values): string
    {
        $name = is_scalar($values['name'] ?? null) ? (string) $values['name'] : '';
        $noun = $scope === 'report_catalog' ? 'reporte' : 'delito';

        return 'Se eliminó el '.$noun.($name !== '' ? ' '.$name : '').'.';
    }

    private function subject(string $scope, mixed $name): ?string
    {
        if (! is_scalar($name) || (string) $name === '') {
            return null;
        }
        if ($scope === 'crime_catalog') {
            return 'Delito '.(string) $name;
        }
        if ($scope === 'report_catalog') {
            return 'Reporte '.(string) $name;
        }

        return null;
    }

    /**
     * @return array{kind: string, text: string, from?: string, to?: string}|null
     */
    private function field(string $key, mixed $before, mixed $after): ?array
    {
        if (! isset(self::LABELS[$key])) {
            return null;
        }
        if (in_array($key, self::COLORS, true)) {
            return [
                'kind' => 'color',
                'text' => self::LABELS[$key],
                'from' => $this->hex($before),
                'to' => $this->hex($after),
            ];
        }

        return $this->text(self::LABELS[$key].': '.$this->value($key, $before).' → '.$this->value($key, $after));
    }

    /** @return array{kind: string, text: string} */
    private function text(string $text): array
    {
        return ['kind' => 'text', 'text' => $text];
    }

    private function value(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'sin dato';
        }
        if ($key === 'alerts_enabled') {
            return $value ? 'activas' : 'pausadas';
        }
        if ($key === 'is_active') {
            return $value ? 'Sí' : 'No';
        }
        if ($key === 'closed_report_factor') {
            return (string) (int) round(((float) $value) * 100).' %';
        }
        if ($key === 'alpha_percent' || $key === 'gamma_percent') {
            return (string) $value.' %';
        }
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $day = \DateTimeImmutable::createFromFormat('Y-m-d', $value);

            return $day instanceof \DateTimeImmutable ? $day->format('d/m/Y') : $value;
        }

        return $this->plain($value);
    }

    private function plain(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'sin dato';
        }
        if (is_bool($value)) {
            return $value ? 'Sí' : 'No';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }

        return 'sin dato';
    }

    private function hex(mixed $value): string
    {
        $color = is_scalar($value) ? (string) $value : '';

        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : 'transparent';
    }
};
