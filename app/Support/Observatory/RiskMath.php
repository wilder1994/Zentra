<?php

declare(strict_types=1);

namespace App\Support\Observatory;

use App\Models\RiskModelParameter;

/** Matriz de criticidad 5×5. R comuna, R sede y R final siguen en 0–100. */
final class RiskMath
{
    public static function score(int $axisA, int $axisB): float
    {
        return (float) ($axisA * $axisB);
    }

    public static function weight(int $axisA, int $axisB): float
    {
        return round((($axisA * $axisB) / 25) * 10, 1);
    }

    public static function cellBand(int $score): string
    {
        if ($score >= 20) {
            return 'CRITICO';
        }
        if ($score >= 12) {
            return 'ALTO';
        }
        if ($score >= 6) {
            return 'MEDIO';
        }

        return 'BAJO';
    }

    /** Nivel del aporte ya decaído. La escala es 0–10, no la de R final. */
    public static function contributionBand(float $aporte): string
    {
        if ($aporte >= 8.0) {
            return 'CRITICO';
        }
        if ($aporte >= 4.8) {
            return 'ALTO';
        }
        if ($aporte >= 2.4) {
            return 'MEDIO';
        }

        return 'BAJO';
    }

    public static function band(float $score, RiskModelParameter $parameters): string
    {
        if ($score >= $parameters->threshold_critical) {
            return 'CRITICO';
        }
        if ($score >= $parameters->threshold_high) {
            return 'ALTO';
        }
        if ($score >= $parameters->threshold_medium) {
            return 'MEDIO';
        }
        if ($score >= $parameters->threshold_low) {
            return 'BAJO';
        }

        return 'INFERIOR';
    }

    public static function lambda(int $halfLifeDays): float
    {
        $days = max(1, $halfLifeDays);

        return log(2) / $days;
    }

    public static function decay(float $lambda, int $days): float
    {
        return exp(-$lambda * max(0, $days));
    }

    /** Aporte 0–10. El factor solo atenúa un folio cerrado; 1.0 deja el producto igual. */
    public static function aporte(float $weight, float $decay, float $closedFactor, bool $folioClosed): float
    {
        $factor = $folioClosed ? max(0.0, min(1.0, $closedFactor)) : 1.0;

        return round($weight * $decay * $factor, 2);
    }

    public static function installationScore(float $weightedSum, int $pointsForFull): float
    {
        $points = max(1, $pointsForFull);

        return min(100.0, round($weightedSum * (100 / $points), 1));
    }

    public static function integrated(RiskModelParameter $parameters, float $commune, float $installation): float
    {
        $alpha = $parameters->alpha();
        $beta = $parameters->beta();
        $gamma = $parameters->gamma();
        $value = ($alpha * $commune)
            + ($beta * $installation)
            + ($gamma * ($commune / 100) * ($installation / 100) * 100);

        return max(0.0, min(100.0, round($value, 1)));
    }
}
