<?php

declare(strict_types=1);

namespace App\Http\Requests\Company;

use App\Models\Client;
use App\Models\SupervisorPost;
use Illuminate\Foundation\Http\FormRequest;

final class StoreClientSupervisorPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        $client = $this->route('client');

        return $client instanceof Client
            && ($client->has_access || $client->has_supervision)
            && ($this->user()?->can('update', $client) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'installation_id' => ['required', 'integer', 'exists:installations,id'],
            'name' => ['required', 'string', 'max:120'],
            'modality_id' => ['required_without:modality', 'nullable', 'integer'],
            'modality' => ['required_without:modality_id', 'nullable', 'integer'],
            'service_days' => ['sometimes', 'array', 'min:1'],
            'service_days.*' => ['integer', 'between:1,7'],
            'serves_holidays' => ['sometimes', 'boolean'],
            'reviews_per_day' => ['sometimes', 'integer', 'between:1,'.SupervisorPost::MAX_REVIEWS_PER_DAY],
            'employee_ids' => ['nullable', 'array'],
            'employee_ids.*' => ['integer', 'exists:employees,id'],
            'is_active' => ['sometimes', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'observations' => ['nullable', 'string', 'max:2000'],
            'vista' => ['nullable', 'in:sitio,puertas,accesos,supervision'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'installation_id' => 'instalación',
            'name' => 'nombre',
            'modality' => 'modalidad',
            'service_days' => 'días de servicio',
            'serves_holidays' => 'servicio en festivos',
            'reviews_per_day' => 'revistas por día',
            'employee_ids' => 'vigilantes',
            'observations' => 'observaciones',
        ];
    }
}
