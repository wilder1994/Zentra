<?php

declare(strict_types=1);

namespace App\Enums;

enum SupervisorFleetDocumentKind: string
{
    case Soat = 'soat';
    case TechnicalReview = 'technical_review';

    public function label(): string
    {
        return match ($this) {
            self::Soat => 'SOAT',
            self::TechnicalReview => 'Tecnomecánica',
        };
    }

    public function dateColumn(): string
    {
        return match ($this) {
            self::Soat => 'soat_expires_at',
            self::TechnicalReview => 'technical_review_expires_at',
        };
    }
}
