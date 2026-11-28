<?php

declare(strict_types=1);

namespace App\Services\Company;

use App\Enums\BloodGroup;
use App\Enums\Sex;
use App\Models\Employee;

/**
 * Fusiona una fila de importación con la ficha: vacío conserva, igual no toca, distinto actualiza.
 */
final class MergeEmployeeImportPayload
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function merge(array $payload, Employee $employee): array
    {
        /** @var list<string> $provided */
        $provided = array_values(array_filter(
            is_array($payload['provided'] ?? null) ? $payload['provided'] : [],
            fn (mixed $key): bool => is_string($key) && $key !== '',
        ));
        $providedMap = array_fill_keys($provided, true);

        $employee->loadMissing(['jobTitle:id,name', 'collaboratorType:id,name']);

        $payload['document_type'] = $this->pickString(
            $providedMap,
            'document_type',
            $payload['document_type'] ?? null,
            (string) $employee->document_type,
        );
        $payload['document_number'] = $this->pickString(
            $providedMap,
            'document_number',
            $payload['document_number'] ?? null,
            (string) $employee->document_number,
        );
        $payload['last_name_paternal'] = $this->pickString(
            $providedMap,
            'last_name_paternal',
            $payload['last_name_paternal'] ?? null,
            (string) $employee->last_name_paternal,
        );
        $payload['last_name_maternal'] = $this->pickString(
            $providedMap,
            'last_name_maternal',
            $payload['last_name_maternal'] ?? null,
            (string) $employee->last_name_maternal,
        );
        $payload['first_names'] = $this->pickString(
            $providedMap,
            'first_names',
            $payload['first_names'] ?? null,
            (string) $employee->first_names,
        );

        $incomingSex = isset($payload['sex']) ? Sex::tryFrom((string) $payload['sex']) : null;
        $currentSex = $employee->sex instanceof Sex ? $employee->sex : Sex::tryFrom((string) $employee->sex);
        $payload['sex'] = $this->pickEnum($providedMap, 'sex', $incomingSex, $currentSex)?->value;

        $payload['birth_date'] = $this->pickString(
            $providedMap,
            'birth_date',
            $payload['birth_date'] ?? null,
            $this->dateString($employee->birth_date),
        );

        $payload['collaborator_type_name'] = $this->pickString(
            $providedMap,
            'collaborator_type',
            $payload['collaborator_type_name'] ?? null,
            (string) ($employee->collaboratorType?->name ?? ''),
            caseInsensitive: true,
        );
        $payload['job_title_name'] = $this->pickString(
            $providedMap,
            'job_title',
            $payload['job_title_name'] ?? null,
            (string) ($employee->jobTitle?->name ?? ''),
            caseInsensitive: true,
        );

        $payload['email'] = $this->pickString(
            $providedMap,
            'email',
            isset($payload['email']) ? mb_strtolower((string) $payload['email']) : null,
            mb_strtolower((string) $employee->email),
        );
        $payload['nationality'] = $this->pickString(
            $providedMap,
            'nationality',
            $payload['nationality'] ?? null,
            (string) $employee->nationality,
        );

        $incomingBlood = isset($payload['blood_group']) ? BloodGroup::tryFrom((string) $payload['blood_group']) : null;
        $currentBlood = $employee->blood_group instanceof BloodGroup
            ? $employee->blood_group
            : BloodGroup::tryFrom((string) $employee->blood_group);
        $payload['blood_group'] = $this->pickEnum($providedMap, 'blood_group', $incomingBlood, $currentBlood)?->value;

        foreach ([
            'birth_department' => 'birth_department',
            'birth_city' => 'birth_city',
            'emergency_phone' => 'emergency_phone',
            'emergency_contact' => 'emergency_contact',
            'document_issue_department' => 'document_issue_department',
            'document_issue_city' => 'document_issue_city',
            'education' => 'education',
            'marital_status' => 'marital_status',
            'phone' => 'phone',
            'residence_city' => 'residence_city',
            'address' => 'address',
            'engagement_type' => 'engagement_type',
            'contributor_type' => 'contributor_type',
            'labor_contract_type' => 'labor_contract_type',
            'eps_code' => 'eps_code',
            'eps_name' => 'eps_name',
            'afp_code' => 'afp_code',
            'afp_name' => 'afp_name',
            'compensation_fund' => 'compensation_fund',
            'arl_name' => 'arl_name',
            'arl_risk_level' => 'arl_risk_level',
        ] as $payloadKey => $attribute) {
            $payload[$payloadKey] = $this->pickNullableString(
                $providedMap,
                $payloadKey,
                $payload[$payloadKey] ?? null,
                $employee->{$attribute},
            );
        }

        $payload['document_issued_at'] = $this->pickNullableString(
            $providedMap,
            'document_issued_at',
            $payload['document_issued_at'] ?? null,
            $this->dateString($employee->document_issued_at),
        );
        $payload['hired_on'] = $this->pickNullableString(
            $providedMap,
            'hired_on',
            $payload['hired_on'] ?? null,
            $this->dateString($employee->hired_on),
        );
        $payload['labor_contract_ends_on'] = $this->pickNullableString(
            $providedMap,
            'labor_contract_ends_on',
            $payload['labor_contract_ends_on'] ?? null,
            $this->dateString($employee->labor_contract_ends_on),
        );
        $payload['left_on'] = $this->pickNullableString(
            $providedMap,
            'left_on',
            $payload['left_on'] ?? null,
            $this->dateString($employee->left_on),
        );

        if (isset($providedMap['has_disability'])) {
            $incoming = (bool) ($payload['has_disability'] ?? false);
            $current = (bool) $employee->has_disability;
            $payload['has_disability'] = $incoming === $current ? $current : $incoming;
        } else {
            $payload['has_disability'] = (bool) $employee->has_disability;
        }

        if (isset($providedMap['same_cost_center'])) {
            $incoming = array_key_exists('same_cost_center', $payload) ? $payload['same_cost_center'] : null;
            $incoming = $incoming === null ? null : (bool) $incoming;
            $current = $employee->same_cost_center === null ? null : (bool) $employee->same_cost_center;
            $payload['same_cost_center'] = $incoming === $current ? $current : $incoming;
        } else {
            $payload['same_cost_center'] = $employee->same_cost_center === null
                ? null
                : (bool) $employee->same_cost_center;
        }

        if (isset($providedMap['children_count'])) {
            $incoming = isset($payload['children_count']) ? (int) $payload['children_count'] : null;
            $current = $employee->children_count === null ? null : (int) $employee->children_count;
            $payload['children_count'] = $incoming === $current ? $current : $incoming;
        } else {
            $payload['children_count'] = $employee->children_count === null
                ? null
                : (int) $employee->children_count;
        }

        unset($payload['provided']);

        return $payload;
    }

    /**
     * @param  array<string, true>  $providedMap
     */
    private function pickString(
        array $providedMap,
        string $key,
        mixed $incoming,
        string $current,
        bool $caseInsensitive = false,
    ): string {
        if (! isset($providedMap[$key])) {
            return $current;
        }

        $value = trim((string) ($incoming ?? ''));
        if ($value === '') {
            return $current;
        }

        if ($caseInsensitive) {
            return mb_strtolower($value) === mb_strtolower($current) ? $current : $value;
        }

        return $value === $current ? $current : $value;
    }

    /**
     * @param  array<string, true>  $providedMap
     */
    private function pickNullableString(
        array $providedMap,
        string $key,
        mixed $incoming,
        mixed $current,
    ): ?string {
        $currentString = $this->nullableString($current);
        if (! isset($providedMap[$key])) {
            return $currentString;
        }

        $value = $this->nullableString($incoming);
        if ($value === null) {
            return $currentString;
        }

        return $value === $currentString ? $currentString : $value;
    }

    /**
     * @template T of \BackedEnum
     *
     * @param  array<string, true>  $providedMap
     * @param  T|null  $incoming
     * @param  T|null  $current
     * @return T|null
     */
    private function pickEnum(array $providedMap, string $key, ?\BackedEnum $incoming, ?\BackedEnum $current): ?\BackedEnum
    {
        if (! isset($providedMap[$key])) {
            return $current;
        }

        if ($incoming === null) {
            return $current;
        }

        return $current !== null && $incoming->value === $current->value ? $current : $incoming;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function dateString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $raw = trim((string) $value);

        return $raw === '' ? null : substr($raw, 0, 10);
    }
}
