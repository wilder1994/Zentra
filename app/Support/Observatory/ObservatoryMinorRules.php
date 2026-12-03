<?php

declare(strict_types=1);

namespace App\Support\Observatory;

use App\Enums\ObservatoryReporterRole;
use Illuminate\Validation\Validator;

/** Alumno y vecino declaran edad. Un menor no va anónimo ni sin autorización de tratamiento. */
final class ObservatoryMinorRules
{
    public static function asksAge(?string $role): bool
    {
        return in_array($role, [
            ObservatoryReporterRole::Alumno->value,
            ObservatoryReporterRole::Vecino->value,
        ], true);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function assert(array $data): void
    {
        $role = $data['reporter_role'] ?? null;
        $role = $role instanceof ObservatoryReporterRole ? $role->value : (string) $role;
        if (! self::asksAge($role)) {
            return;
        }

        if (! array_key_exists('is_adult', $data) || $data['is_adult'] === null) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'is_adult' => 'Indica si eres mayor de edad.',
            ]);
        }

        if ($data['is_adult'] === false && ($data['is_anonymous'] ?? false)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'is_anonymous' => 'Un menor no puede reportar en anónimo.',
            ]);
        }

        if ($data['is_adult'] === false && ! ($data['minor_treatment_accepted'] ?? false)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'minor_treatment_accepted' => 'Marca la autorización para enviar el reporte.',
            ]);
        }
    }

    public static function after(Validator $validator, callable $role, callable $adult, callable $anonymous, callable $accepted): void
    {
        $validator->after(function (Validator $validator) use ($role, $adult, $anonymous, $accepted): void {
            if (! self::asksAge($role())) {
                return;
            }

            if ($adult() === false && $anonymous()) {
                $validator->errors()->add('is_anonymous', 'Un menor no puede reportar en anónimo.');
            }

            if ($adult() === false && ! $accepted()) {
                $validator->errors()->add('minor_treatment_accepted', 'Marca la autorización para enviar el reporte.');
            }
        });
    }
};
