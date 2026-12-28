<?php

declare(strict_types=1);

namespace App\Enums;

enum SupervisorFleetOwnerType: string
{
    case Company = 'company';
    case User = 'user';

    public function label(): string
    {
        return match ($this) {
            self::Company => 'Empresa',
            self::User => 'Usuario',
        };
    }
}
