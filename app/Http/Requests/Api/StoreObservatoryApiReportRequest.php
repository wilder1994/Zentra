<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Enums\ObservatoryReporterRole;
use App\Support\Observatory\ObservatoryMinorRules;
use App\Support\Observatory\ObservatoryPhotoInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreObservatoryApiReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('observatory.view') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'installation_id' => ['required', 'integer'],
            'kind' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'min:10', 'max:2000'],
            'is_anonymous' => ['sometimes', 'boolean'],
            'reporter_role' => ['nullable', 'string', Rule::in([
                ObservatoryReporterRole::Rector->value,
                ObservatoryReporterRole::Apoyo->value,
                ObservatoryReporterRole::Integracion->value,
                ObservatoryReporterRole::Alumno->value,
                ObservatoryReporterRole::Padre->value,
                ObservatoryReporterRole::Vecino->value,
            ])],
            'is_adult' => [Rule::requiredIf(fn (): bool => $this->asksAge()), 'nullable', 'boolean'],
            'minor_treatment_accepted' => ['sometimes', 'boolean'],
            'reporter_name' => ['nullable', 'string', 'max:120'],
            'reporter_phone' => ['nullable', 'string', 'max:30'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            ...ObservatoryPhotoInput::linkRules(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        ObservatoryMinorRules::after(
            $validator,
            fn (): string => (string) $this->input('reporter_role'),
            fn (): ?bool => $this->exists('is_adult') ? $this->boolean('is_adult') : null,
            fn (): bool => $this->boolean('is_anonymous'),
            fn (): bool => $this->boolean('minor_treatment_accepted'),
        );
    }

    private function asksAge(): bool
    {
        return ObservatoryMinorRules::asksAge((string) $this->input('reporter_role'));
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'installation_id' => 'colegio',
            'kind' => 'riesgo endógeno',
            'body' => 'descripción',
        ];
    }
}
