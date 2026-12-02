<?php

declare(strict_types=1);

namespace Tests\Unit\Observatory;

use App\Models\RiskModelParameter;
use App\Support\Observatory\RiskMath;
use PHPUnit\Framework\TestCase;

final class RiskMathTest extends TestCase
{
    public function test_santa_librada_matches_the_sheet(): void
    {
        $parameters = new RiskModelParameter([
            'alpha_percent' => 55,
            'gamma_percent' => 15,
            'half_life_days' => 23,
            'report_points_for_full' => 40,
            'threshold_low' => 0,
            'threshold_medium' => 30,
            'threshold_high' => 60,
            'threshold_critical' => 80,
        ]);

        $installation = RiskMath::installationScore(16.55, 40);
        $final = RiskMath::integrated($parameters, 100.0, $installation);

        $this->assertSame(41.4, $installation);
        $this->assertSame(79.8, $final);
        $this->assertSame('ALTO', RiskMath::band($final, $parameters));
        $this->assertSame(0.55, $parameters->alpha());
        $this->assertSame(0.45, $parameters->beta());
    }

    public function test_decay_halves_the_weight_at_the_configured_day(): void
    {
        $lambda = RiskMath::lambda(23);
        $factor = RiskMath::decay($lambda, 23);

        $this->assertEqualsWithDelta(0.5, $factor, 0.0001);
        $this->assertSame(10.0, RiskMath::weight(5, 5));
        $this->assertSame(25.0, RiskMath::score(5, 5));
        $this->assertSame('CRITICO', RiskMath::cellBand(25));
        $this->assertSame('ALTO', RiskMath::cellBand(16));
        $this->assertSame('MEDIO', RiskMath::cellBand(10));
        $this->assertSame('BAJO', RiskMath::cellBand(5));
        $this->assertSame('CRITICO', RiskMath::contributionBand(8.0));
        $this->assertSame('BAJO', RiskMath::contributionBand(2.0));
    }

    public function test_band_uses_the_low_threshold_and_stays_bajo_when_it_is_zero(): void
    {
        $open = new RiskModelParameter([
            'threshold_low' => 0,
            'threshold_medium' => 30,
            'threshold_high' => 60,
            'threshold_critical' => 80,
        ]);
        $raised = new RiskModelParameter([
            'threshold_low' => 20,
            'threshold_medium' => 30,
            'threshold_high' => 60,
            'threshold_critical' => 80,
        ]);

        $this->assertSame('BAJO', RiskMath::band(10, $open));
        $this->assertSame('INFERIOR', RiskMath::band(10, $raised));
        $this->assertSame('BAJO', RiskMath::band(20, $raised));
    }

    public function test_closed_folio_factor_keeps_the_aporte_until_it_is_reduced(): void
    {
        $this->assertSame(10.0, RiskMath::aporte(10.0, 1.0, 1.0, true));
        $this->assertSame(5.0, RiskMath::aporte(10.0, 1.0, 0.5, true));
        $this->assertSame(10.0, RiskMath::aporte(10.0, 1.0, 0.5, false));
    }
}
