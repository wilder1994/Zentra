<?php

declare(strict_types=1);

namespace App\Services\Company;

use App\Domain\Employee\Data\SaveEmployeeData;
use App\Models\CompanyCollaboratorType;
use App\Models\CompanyJobTitle;
use App\Models\Employee;
use App\Models\SecurityCompany;
use App\Services\Personnel\EmployeeIndexingQuota;
use App\Support\Catalog\CompanyEntitlements;
use Illuminate\Validation\ValidationException;

final class ManageEmployeeService
{
    public function __construct(
        private readonly EmployeeIndexingQuota $indexingQuota,
        private readonly RecordEmployeeChangeService $changes,
    ) {}

    public function create(SaveEmployeeData $data, bool $active = true): Employee
    {
        $this->assertJobTitle($data);
        $this->assertCollaboratorType($data);
        if ($active) {
            $this->assertEmployeeCap($data->securityCompanyId);
        }
        $this->assertUniqueDocument($data);
        $this->assertUniqueEmail($data);

        $ceasedOn = $data->leftOn !== null && $data->leftOn !== ''
            ? substr($data->leftOn, 0, 10)
            : now()->toDateString();

        $employee = Employee::query()->create($this->attributes($data) + [
            'is_active' => $active,
            'indexing_enabled' => $active && $this->indexingQuota->canEnable($data->securityCompanyId),
            'ceased_at' => $active ? null : $ceasedOn,
        ]);

        $this->changes->record(
            $employee,
            'created',
            $active ? 'Alta de ficha.' : 'Alta de ficha archivada.',
            $active ? null : 'Carga masiva.',
        );

        return $employee;
    }

    public function update(Employee $employee, SaveEmployeeData $data): Employee
    {
        $this->assertJobTitle($data, $employee);
        $this->assertCollaboratorType($data, $employee);
        $this->assertUniqueDocument($data, $employee->id);
        $this->assertUniqueEmail($data, $employee->id);

        $before = $this->snapshot($employee);
        $employee->update($this->attributes($data));
        $employee = $employee->refresh()->load(['jobTitle', 'collaboratorType']);
        $this->recordFieldChanges($employee, $before);

        return $employee;
    }

    public function archive(Employee $employee, string $observations): Employee
    {
        $note = $this->requiredNote($observations);

        if (! $employee->is_active) {
            return $employee;
        }

        $employee->supervisorPosts()->detach();
        $employee->update([
            'is_active' => false,
            'ceased_at' => now()->toDateString(),
        ]);
        $employee->user?->update(['is_active' => false]);
        $employee = $employee->refresh();
        $this->changes->record($employee, 'archived', 'Archivado. Se quitaron las asignaciones y se apagó el acceso.', $note);

        return $employee;
    }

    public function restore(Employee $employee, string $observations): Employee
    {
        $note = $this->requiredNote($observations);

        if ($employee->is_active) {
            return $employee;
        }

        $this->assertEmployeeCap((int) $employee->security_company_id, 'No puedes restaurar este empleado:');

        $indexing = (bool) $employee->indexing_enabled;
        if ($indexing && ! $this->indexingQuota->canEnable((int) $employee->security_company_id)) {
            $indexing = false;
        }

        $employee->update([
            'is_active' => true,
            'indexing_enabled' => $indexing,
            'ceased_at' => null,
        ]);
        $employee = $employee->refresh();
        $this->changes->record($employee, 'unarchived', 'Desarchivado. El acceso sigue apagado.', $note);

        return $employee;
    }

    /**
     * Estado venido del Excel. Activo restaura la ficha y deja el acceso apagado.
     * Inactivo archiva; el cese es la fecha de retiro de esa fila o, si no viene, hoy.
     */
    public function applyImportedStatus(Employee $employee, bool $active, ?string $ceasedOn): Employee
    {
        if ($active) {
            if ($employee->is_active) {
                return $employee;
            }

            $this->assertEmployeeCap((int) $employee->security_company_id, 'No puedes restaurar este empleado:');
            $employee->update([
                'is_active' => true,
                'ceased_at' => null,
            ]);
            $employee = $employee->refresh();
            $this->changes->record($employee, 'unarchived', 'Desarchivado desde la carga masiva. El acceso sigue apagado.', 'Carga masiva.');

            return $employee;
        }

        if (! $employee->is_active) {
            return $employee;
        }

        $date = is_string($ceasedOn) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ceasedOn) === 1
            ? $ceasedOn
            : now()->toDateString();

        $employee->supervisorPosts()->detach();
        $employee->update([
            'is_active' => false,
            'ceased_at' => $date,
        ]);
        $employee->user?->update(['is_active' => false]);
        $employee = $employee->refresh();
        $this->changes->record($employee, 'archived', 'Archivado desde la carga masiva. Se quitaron las asignaciones y se apagó el acceso.', 'Carga masiva.');

        return $employee;
    }

    private function requiredNote(string $observations): string
    {
        $note = trim($observations);
        if ($note === '') {
            throw ValidationException::withMessages([
                'observations' => 'Indica la observación de este cambio.',
            ]);
        }

        return $note;
    }

    /** @return array<string, string> */
    private function snapshot(Employee $employee): array
    {
        $employee->loadMissing(['jobTitle', 'collaboratorType']);

        return [
            'Nombre' => $employee->fullName(),
            'Documento' => trim($employee->document_type.' '.$employee->document_number),
            'Cargo' => (string) ($employee->jobTitle?->name ?? '—'),
            'Tipo' => (string) ($employee->collaboratorType?->name ?? '—'),
            'Teléfono' => (string) ($employee->phone ?: '—'),
            'Correo' => (string) ($employee->email ?: '—'),
            'Ingreso' => $employee->hired_on?->format('d/m/Y') ?? '—',
            'Fecha de retiro' => $employee->left_on?->format('d/m/Y') ?? '—',
            'EPS' => (string) ($employee->eps_name ?: '—'),
        ];
    }

    /** @param array<string, string> $before */
    private function recordFieldChanges(Employee $employee, array $before): void
    {
        $after = $this->snapshot($employee);
        $parts = [];
        foreach ($before as $label => $value) {
            $next = $after[$label] ?? '—';
            if ($next !== $value) {
                $parts[] = $label.' «'.$value.'» → «'.$next.'»';
            }
        }

        if ($parts === []) {
            return;
        }

        $this->changes->record($employee, 'updated', 'Cambio de ficha: '.implode('; ', $parts).'.');
    }

    /** @return array<string, mixed> */
    private function attributes(SaveEmployeeData $data): array
    {
        return [
            'security_company_id' => $data->securityCompanyId,
            'job_title_id' => $data->jobTitleId,
            'document_type' => $data->documentType,
            'document_number' => $data->documentNumber,
            'last_name_paternal' => $data->lastNamePaternal,
            'last_name_maternal' => $data->lastNameMaternal,
            'first_names' => $data->firstNames,
            'sex' => $data->sex,
            'birth_date' => $data->birthDate,
            'collaborator_type_id' => $data->collaboratorTypeId,
            'email' => $data->email,
            'nationality' => $data->nationality,
            'blood_group' => $data->bloodGroup,
            'birth_department' => $data->birthDepartment,
            'birth_city' => $data->birthCity,
            'emergency_phone' => $data->emergencyPhone,
            'emergency_contact' => $data->emergencyContact,
            'has_disability' => $data->hasDisability,
            'document_issue_department' => $data->documentIssueDepartment,
            'document_issue_city' => $data->documentIssueCity,
            'document_issued_at' => $data->documentIssuedAt,
            'same_cost_center' => $data->sameCostCenter,
            'education' => $data->education,
            'marital_status' => $data->maritalStatus,
            'children_count' => $data->childrenCount,
            'phone' => $data->phone,
            'residence_city' => $data->residenceCity,
            'address' => $data->address,
            'engagement_type' => $data->engagementType,
            'contributor_type' => $data->contributorType,
            'labor_contract_type' => $data->laborContractType,
            'hired_on' => $data->hiredOn,
            'labor_contract_ends_on' => $data->laborContractEndsOn,
            'left_on' => $data->leftOn,
            'eps_code' => $data->epsCode,
            'eps_name' => $data->epsName,
            'afp_code' => $data->afpCode,
            'afp_name' => $data->afpName,
            'compensation_fund' => $data->compensationFund,
            'arl_name' => $data->arlName,
            'arl_risk_level' => $data->arlRiskLevel,
        ];
    }

    private function assertEmployeeCap(int $companyId, string $action = 'No puedes crear este empleado:'): void
    {
        $company = SecurityCompany::query()->find($companyId);
        if ($company === null) {
            return;
        }

        $entitlements = CompanyEntitlements::for($company);
        $cap = $entitlements->employeeCap();
        if ($cap <= 0) {
            return;
        }

        $used = Employee::query()
            ->where('security_company_id', $companyId)
            ->where('is_active', true)
            ->count();

        if ($used >= $cap) {
            $plan = $entitlements->metal()?->label() ?? 'tu plan';
            $extra = (int) $company->extra_employees;
            $detail = $extra > 0
                ? "{$entitlements->planEmployeeCap()} del plan {$plan} + {$extra} adicionales"
                : "plan {$plan}";

            throw ValidationException::withMessages([
                'document_number' => "{$action} tu cupo es de {$cap} empleados activos ({$detail}) y ya tienes {$used}. Archiva un empleado o pide más cupo con «Solicitar ampliación».",
            ]);
        }
    }

    private function assertJobTitle(SaveEmployeeData $data, ?Employee $employee = null): void
    {
        $ok = CompanyJobTitle::query()
            ->whereKey($data->jobTitleId)
            ->where('security_company_id', $data->securityCompanyId)
            ->where(function ($query) use ($employee): void {
                $query->where('is_active', true);
                if ($employee !== null) {
                    $query->orWhere('id', $employee->job_title_id);
                }
            })
            ->exists();

        if (! $ok) {
            throw ValidationException::withMessages([
                'job_title_id' => 'Selecciona un cargo activo de la empresa.',
            ]);
        }
    }

    private function assertCollaboratorType(SaveEmployeeData $data, ?Employee $employee = null): void
    {
        $ok = CompanyCollaboratorType::query()
            ->whereKey($data->collaboratorTypeId)
            ->where('security_company_id', $data->securityCompanyId)
            ->where(function ($query) use ($employee): void {
                $query->where('is_active', true);
                if ($employee !== null) {
                    $query->orWhere('id', $employee->collaborator_type_id);
                }
            })
            ->exists();

        if (! $ok) {
            throw ValidationException::withMessages([
                'collaborator_type_id' => 'Selecciona un tipo de colaborador activo de la empresa.',
            ]);
        }
    }

    private function assertUniqueDocument(SaveEmployeeData $data, ?int $ignoreId = null): void
    {
        $exists = Employee::query()
            ->where('security_company_id', $data->securityCompanyId)
            ->where('document_number', $data->documentNumber)
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'document_number' => 'Ya existe un empleado con este documento en la empresa.',
            ]);
        }
    }

    private function assertUniqueEmail(SaveEmployeeData $data, ?int $ignoreId = null): void
    {
        $exists = Employee::query()
            ->where('security_company_id', $data->securityCompanyId)
            ->where('email', $data->email)
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'email' => 'Ya existe un empleado con este correo en la empresa.',
            ]);
        }
    }
}
