<?php

declare(strict_types=1);

namespace App\Support\Observatory;

use App\Models\User;

/** Quién abre la documentación del Observatorio: plataforma o quien gestiona ajustes de su empresa. */
final class ObservatoryDocsAccess
{
    public static function allows(?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        return $user->hasRole('super-admin')
            || $user->can('company.settings.view')
            || $user->can('company.settings.manage');
    }
}
