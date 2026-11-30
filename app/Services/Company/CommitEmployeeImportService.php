<?php

declare(strict_types=1);

namespace App\Services\Company;

use App\Domain\Employee\Data\SaveEmployeeData;
use App\Enums\BloodGroup;
use App\Enums\Sex;
use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CommitEmployeeImportService
{
    public function __construct(
        private readonly PreviewEmployeeImportService $previewEmployeeImportService,
        private readonly ManageCompanyJobTitleService $manageCompanyJobTitleService,
        private readonly ManageCompanyCollaboratorTypeService $manageCompanyCollaboratorTypeService,
        private readonly ManageEmployeeService $manageEmployeeService,
        private readonly MergeEmployeeImportPayload $mergeEmployeeImportPayload,
    ) {}

    public function execute(int $companyId, int $userId): int
    {
        set_time_limit(180);

        $preview = $this->previewEmployeeImportService->get($companyId, $userId);
        if ($preview === null) {
            throw ValidationException::withMessages([
                'import' => 'No hay una revisión vigente. Vuelve a cargar el archivo.',
            ]);
        }

        $rows = $preview['rows'] ?? [];
        $hasRowError = (int) ($preview['error'] ?? 0) > 0;
        if (! $hasRowError) {
            foreach ($rows as $row) {
                if (($row['status'] ?? '') === 'error') {
                    $hasRowError = true;
                    break;
                }
            }
        }

        if ($hasRowError) {
            throw ValidationException::withMessages([
                'import' => 'Hay filas con error. Corrígelas antes de aceptar.',
            ]);
        }

        $created = 0;

        $titleIds = [];
        $typeIds = [];

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::transaction(function () use ($chunk, $companyId, &$created, &$titleIds, &$typeIds): void {
            foreach ($chunk as $row) {
                $payload = $row['payload'] ?? null;
                if (! is_array($payload)) {
                    continue;
                }

                $provided = is_array($payload['provided'] ?? null) ? $payload['provided'] : [];
                $statusProvided = in_array('employment_status', $provided, true);
                $importActive = $statusProvided && is_bool($payload['is_active'] ?? null)
                    ? $payload['is_active']
                    : null;
                $excelLeftOn = in_array('left_on', $provided, true) && is_string($payload['left_on'] ?? null)
                    ? $payload['left_on']
                    : null;

                $employeeId = isset($payload['employee_id']) ? (int) $payload['employee_id'] : 0;
                $employee = null;
                if ($employeeId > 0) {
                    $employee = Employee::query()
                        ->where('security_company_id', $companyId)
                        ->whereKey($employeeId)
                        ->with(['jobTitle:id,name', 'collaboratorType:id,name'])
                        ->first();
                    if ($employee === null) {
                        continue;
                    }
                    $payload = $this->mergeEmployeeImportPayload->merge($payload, $employee);
                }

                $titleName = (string) $payload['job_title_name'];
                $titleKey = mb_strtolower($titleName);
                if (! isset($titleIds[$titleKey])) {
                    $titleIds[$titleKey] = $this->manageCompanyJobTitleService
                        ->findOrCreate($companyId, $titleName)
                        ->id;
                }

                $typeName = (string) $payload['collaborator_type_name'];
                $typeKey = mb_strtolower($typeName);
                if (! isset($typeIds[$typeKey])) {
                    $typeIds[$typeKey] = $this->manageCompanyCollaboratorTypeService
                        ->findOrCreate($companyId, $typeName)
                        ->id;
                }

                $data = new SaveEmployeeData(
                    securityCompanyId: $companyId,
                    jobTitleId: $titleIds[$titleKey],
                    documentType: (string) $payload['document_type'],
                    documentNumber: (string) $payload['document_number'],
                    lastNamePaternal: (string) $payload['last_name_paternal'],
                    lastNameMaternal: (string) $payload['last_name_maternal'],
                    firstNames: (string) $payload['first_names'],
                    sex: Sex::from((string) $payload['sex']),
                    birthDate: (string) $payload['birth_date'],
                    collaboratorTypeId: $typeIds[$typeKey],
                    email: (string) $payload['email'],
                    nationality: (string) $payload['nationality'],
                    bloodGroup: BloodGroup::from((string) $payload['blood_group']),
                    birthDepartment: $payload['birth_department'] ?? null,
                    birthCity: $payload['birth_city'] ?? null,
                    emergencyPhone: $payload['emergency_phone'] ?? null,
                    emergencyContact: $payload['emergency_contact'] ?? null,
                    hasDisability: (bool) ($payload['has_disability'] ?? false),
                    documentIssueDepartment: $payload['document_issue_department'] ?? null,
                    documentIssueCity: $payload['document_issue_city'] ?? null,
                    documentIssuedAt: $payload['document_issued_at'] ?? null,
                    sameCostCenter: array_key_exists('same_cost_center', $payload)
                        ? ($payload['same_cost_center'] === null ? null : (bool) $payload['same_cost_center'])
                        : null,
                    education: $payload['education'] ?? null,
                    maritalStatus: $payload['marital_status'] ?? null,
                    childrenCount: isset($payload['children_count']) ? (int) $payload['children_count'] : null,
                    phone: $payload['phone'] ?? null,
                    residenceCity: $payload['residence_city'] ?? null,
                    address: $payload['address'] ?? null,
                    engagementType: $payload['engagement_type'] ?? null,
                    contributorType: $payload['contributor_type'] ?? null,
                    laborContractType: $payload['labor_contract_type'] ?? null,
                    hiredOn: $payload['hired_on'] ?? null,
                    laborContractEndsOn: $payload['labor_contract_ends_on'] ?? null,
                    leftOn: $payload['left_on'] ?? null,
                    epsCode: $payload['eps_code'] ?? null,
                    epsName: $payload['eps_name'] ?? null,
                    afpCode: $payload['afp_code'] ?? null,
                    afpName: $payload['afp_name'] ?? null,
                    compensationFund: $payload['compensation_fund'] ?? null,
                    arlName: $payload['arl_name'] ?? null,
                    arlRiskLevel: $payload['arl_risk_level'] ?? null,
                );

                if ($employee !== null) {
                    $this->manageEmployeeService->update($employee, $data);
                    if ($importActive !== null) {
                        $this->manageEmployeeService->applyImportedStatus($employee->refresh(), $importActive, $excelLeftOn);
                    }
                } elseif ($importActive === false) {
                    $this->manageEmployeeService->create($data, false);
                } else {
                    $this->manageEmployeeService->create($data);
                }
                $created++;
            }
            });
        }

        $this->previewEmployeeImportService->forget($companyId, $userId);

        return $created;
    }
}
