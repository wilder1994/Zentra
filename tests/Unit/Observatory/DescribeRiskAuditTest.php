<?php

declare(strict_types=1);

namespace Tests\Unit\Observatory;

use App\Models\RiskModelAuditLog;
use App\Support\Observatory\DescribeRiskAudit;
use Tests\TestCase;

final class DescribeRiskAuditTest extends TestCase
{
    public function test_parameters_and_figures_read_as_sentences(): void
    {
        $describe = new DescribeRiskAudit;
        $parameters = new RiskModelAuditLog([
            'scope' => 'parameters',
            'target_key' => 'parameters',
            'old_values' => ['closed_report_factor' => '1.00', 'alerts_enabled' => true],
            'new_values' => ['closed_report_factor' => '0.50', 'alerts_enabled' => false],
        ]);
        $text = implode(' ', array_column($describe->lines($parameters), 'text'));

        $this->assertStringContainsString('Factor del folio cerrado: 100 % → 50 %', $text);
        $this->assertStringContainsString('Alertas: activas → pausadas', $text);
        $this->assertStringNotContainsString('closed_report_factor', $text);

        $figures = new RiskModelAuditLog([
            'scope' => 'crime_figures',
            'target_key' => 'figures:2026',
            'old_values' => ['22:4' => 0, 'v02:4' => 1],
            'new_values' => ['22:4' => 12, 'v02:4' => 3],
        ]);
        $figureText = implode(' ', array_column($describe->lines($figures, ['22' => 'Comuna 22', 'v02' => 'El Estero'], [4 => 'Hurtos']), 'text'));

        $this->assertStringContainsString('Comuna 22, Hurtos, 2026: 0 → 12', $figureText);
        $this->assertStringContainsString('El Estero, Hurtos, 2026: 1 → 3', $figureText);
        $this->assertStringNotContainsString('22:4', $figureText);
    }
};
