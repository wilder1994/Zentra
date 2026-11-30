<?php

declare(strict_types=1);

namespace App\Services\Company;

use App\Enums\BloodGroup;
use App\Enums\Sex;
use App\Models\CompanyCollaboratorType;
use App\Models\CompanyJobTitle;
use App\Models\Employee;
use App\Models\IdentityDocumentType;
use App\Support\Employee\EmployeeExcelSchema;
use App\Support\Employee\LoadEmployeeImportSheet;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

final class PreviewEmployeeImportService
{
    public const CACHE_TTL_SECONDS = 1800;

    public const MAX_ROWS = 10000;

    public function cacheKey(int $companyId, int $userId): string
    {
        return "employee-imports/{$companyId}-{$userId}.json";
    }

    /** @return array<string, mixed> */
    public function previewFile(UploadedFile $file, int $companyId): array
    {
        set_time_limit(180);

        $path = $file->getRealPath();
        if ($path === false || ! is_file($path)) {
            throw new InvalidArgumentException('No se pudo leer el Excel.');
        }

        $loader = new LoadEmployeeImportSheet();
        $sheet = $loader->load($path);

        $headers = [];
        $highestColumnIndex = min(
            LoadEmployeeImportSheet::MAX_COLUMNS,
            Coordinate::columnIndexFromString($sheet->getHighestColumn()),
        );
        $headerCount = max($highestColumnIndex, count(EmployeeExcelSchema::headers()));
        for ($column = 1; $column <= $headerCount; $column++) {
            $headers[] = trim((string) $sheet->getCell(EmployeeExcelSchema::cellAddress($column, 1))->getFormattedValue());
        }

        $map = EmployeeExcelSchema::mapHeaderIndexes($headers);
        $highestRow = min($loader->lastDataRow(), max(1, (int) $sheet->getHighestDataRow()));
        $lookup = $this->companyLookup($companyId);
        $rows = [];

        for ($line = 2; $line <= $highestRow; $line++) {
            $values = [];
            foreach ($map as $key => $index) {
                $cell = $sheet->getCell(EmployeeExcelSchema::cellAddress($index + 1, $line));
                $values[$key] = $this->cellString($cell, $key);
            }

            if ($this->isEmptyRow($values) || trim((string) ($values['document_number'] ?? '')) === '') {
                continue;
            }

            $rows[] = $this->validateRow($values, $line, $lookup);
        }

        try {
            return $this->finalize($rows, $companyId);
        } finally {
            $loader->release($sheet);
        }
    }

    /** @return array<string, mixed> */
    public function previewPaste(string $paste, int $companyId): array
    {
        $lines = preg_split("/\r\n|\n|\r/", trim($paste)) ?: [];
        $lines = array_values(array_filter($lines, fn (string $line): bool => trim($line) !== ''));

        if ($lines === []) {
            throw new InvalidArgumentException('No hay filas para revisar.');
        }

        $headers = $this->splitRow($lines[0]);
        $map = EmployeeExcelSchema::mapHeaderIndexes($headers);
        $lookup = $this->companyLookup($companyId);
        $rows = [];

        foreach (array_slice($lines, 1) as $offset => $line) {
            $cells = $this->splitRow($line);
            $values = [];
            foreach ($map as $key => $index) {
                $values[$key] = trim((string) ($cells[$index] ?? ''));
            }

            if ($this->isEmptyRow($values)) {
                continue;
            }

            $rows[] = $this->validateRow($values, $offset + 2, $lookup);
        }

        return $this->finalize($rows, $companyId);
    }

    /** @param array<string, mixed> $preview */
    public function put(int $companyId, int $userId, array $preview): void
    {
        Storage::disk('local')->put(
            $this->cacheKey($companyId, $userId),
            json_encode($preview, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );
    }

    /** @return array<string, mixed>|null */
    public function get(int $companyId, int $userId): ?array
    {
        $path = $this->cacheKey($companyId, $userId);
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return null;
        }

        if ($disk->lastModified($path) < now()->subSeconds(self::CACHE_TTL_SECONDS)->getTimestamp()) {
            $disk->delete($path);

            return null;
        }

        try {
            $preview = json_decode($disk->get($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $disk->delete($path);

            return null;
        }

        return is_array($preview) ? $preview : null;
    }

    public function forget(int $companyId, int $userId): void
    {
        Storage::disk('local')->delete($this->cacheKey($companyId, $userId));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function finalize(array $rows, int $companyId): array
    {
        if ($rows === []) {
            throw new InvalidArgumentException('El archivo no tiene filas de empleados.');
        }

        if (count($rows) > self::MAX_ROWS) {
            throw new InvalidArgumentException('Máximo '.self::MAX_ROWS.' filas por carga.');
        }

        $this->flagInternalDuplicates($rows);

        $ok = 0;
        $error = 0;
        $warning = 0;
        foreach ($rows as $row) {
            if ($row['status'] === 'error') {
                $error++;
            } elseif ($row['status'] === 'warning') {
                $warning++;
                $ok++;
            } else {
                $ok++;
            }
        }

        return [
            'company_id' => $companyId,
            'ok' => $ok,
            'error' => $error,
            'warning' => $warning,
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, string>  $values
     * @param  array{titles: array<string, true>, types: array<string, true>, documents: array<string, array{id: int, email: string, job_title: string, phone: ?string, first_names: string, last_name_paternal: string, last_name_maternal: string}>, emails: array<string, array{id: int}>, document_types: array<string, string>}  $lookup
     * @return array<string, mixed>
     */
    private function validateRow(array $values, int $line, array $lookup): array
    {
        $errors = [];
        $warnings = [];
        $provided = $this->providedKeys($values);

        $documentNumber = trim($values['document_number']);
        if ($documentNumber === '') {
            $errors[] = 'Falta el número de documento.';
        }

        $existingByDocument = ($documentNumber !== '' && isset($lookup['documents'][$documentNumber]))
            ? $lookup['documents'][$documentNumber]
            : null;
        $isUpdate = $existingByDocument !== null;

        $documentTypeKey = mb_strtolower(trim($values['document_type']));
        $documentType = $documentTypeKey === ''
            ? null
            : ($lookup['document_types'][$documentTypeKey] ?? null);
        if (isset($provided['document_type']) && $documentType === null) {
            $errors[] = 'Tipo de documento no válido.';
        }
        if (! $isUpdate && $documentType === null) {
            $errors[] = 'Tipo de documento no válido.';
        }

        $lastNamePaternal = trim($values['last_name_paternal']);
        $lastNameMaternal = trim($values['last_name_maternal']);
        $firstNames = trim($values['first_names']);
        if (! $isUpdate) {
            if ($firstNames === '') {
                $errors[] = 'Faltan los nombres.';
            }
            if ($lastNamePaternal === '' && $lastNameMaternal === '') {
                $errors[] = 'Indica al menos un apellido (paterno o materno).';
            }
        }

        $sexRaw = trim($values['sex']);
        $sex = $sexRaw === '' ? null : Sex::tryParse($values['sex']);
        if (isset($provided['sex']) && $sex === null) {
            $errors[] = 'Sexo debe ser Hombre o Mujer.';
        }
        if (! $isUpdate && $sex === null) {
            $errors[] = 'Sexo debe ser Hombre o Mujer.';
        }

        $collaboratorType = trim($values['collaborator_type']);
        if (! $isUpdate && $collaboratorType === '') {
            $errors[] = 'Falta el tipo de colaborador.';
        }

        $createsCollaboratorType = false;
        if ($collaboratorType !== '') {
            if (! isset($lookup['types'][mb_strtolower($collaboratorType)])) {
                $createsCollaboratorType = true;
                $warnings[] = 'Se creará el tipo de colaborador «'.$collaboratorType.'».';
            }
        }

        $jobTitle = trim($values['job_title']);
        if (! $isUpdate && $jobTitle === '') {
            $errors[] = 'Falta el cargo.';
        }

        $createsJobTitle = false;
        if ($jobTitle !== '') {
            if (! isset($lookup['titles'][mb_strtolower($jobTitle)])) {
                $createsJobTitle = true;
                $warnings[] = 'Se creará el cargo «'.$jobTitle.'».';
            }
        }

        $assignmentFilled = [];
        foreach (EmployeeExcelSchema::assignmentKeys() as $key) {
            if (trim($values[$key]) !== '') {
                $assignmentFilled[] = $key;
            }
        }
        if ($assignmentFilled !== []) {
            $warnings[] = 'Razón social, instalaciones, sector y puesto se ignoran: en Zentra el puesto se asigna en la ficha del cliente.';
        }

        $birthRaw = trim($values['birth_date']);
        $birthDate = $birthRaw === '' ? null : $this->parseDateString($values['birth_date']);
        if (isset($provided['birth_date'])) {
            if ($birthDate === null) {
                $errors[] = 'Fecha de nacimiento inválida.';
            } elseif ($birthDate >= now()->toDateString()) {
                $errors[] = 'La fecha de nacimiento debe ser anterior a hoy.';
            }
        } elseif (! $isUpdate) {
            $errors[] = 'Fecha de nacimiento inválida.';
        }

        $email = mb_strtolower(trim($values['email']));
        if (isset($provided['email'])) {
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'El correo (Email Ficha) es obligatorio y debe ser válido.';
            }
        } elseif (! $isUpdate) {
            $errors[] = 'El correo (Email Ficha) es obligatorio y debe ser válido.';
        }

        $nationality = trim($values['nationality']);
        if (! $isUpdate && $nationality === '') {
            $errors[] = 'Falta la nacionalidad.';
        }

        $bloodRaw = trim($values['blood_group']);
        $bloodGroup = $bloodRaw === '' ? null : BloodGroup::tryParse($values['blood_group']);
        if (isset($provided['blood_group']) && $bloodGroup === null) {
            $errors[] = 'Grupo sanguíneo no válido.';
        }
        if (! $isUpdate && $bloodGroup === null) {
            $errors[] = 'Grupo sanguíneo no válido.';
        }

        $issuedAt = trim($values['document_issued_at']) === ''
            ? null
            : $this->parseDateString($values['document_issued_at']);
        if (trim($values['document_issued_at']) !== '' && $issuedAt === null) {
            $errors[] = 'Fecha de expedición inválida.';
        }

        $employmentRaw = trim((string) ($values['employment_status'] ?? ''));
        $employmentActive = $this->parseEmploymentStatus($employmentRaw);
        if ($employmentRaw !== '' && $employmentActive === null) {
            $errors[] = 'Estado debe ser Activo o Inactivo.';
        }

        $emailForChecks = $email !== '' ? $email : mb_strtolower((string) ($existingByDocument['email'] ?? ''));
        $existingByEmail = ($emailForChecks !== '' && filter_var($emailForChecks, FILTER_VALIDATE_EMAIL) && isset($lookup['emails'][$emailForChecks]))
            ? $lookup['emails'][$emailForChecks]
            : null;

        if ($isUpdate) {
            $changeLabels = $this->updateChangeLabels($values, $provided, $existingByDocument, $jobTitle, $employmentActive);
            if ($changeLabels !== []) {
                $warnings[] = 'Ya existe. Se actualizará: '.implode(', ', $changeLabels).'.';
            } else {
                $warnings[] = 'Ya existe. Sin cambios en la ficha (celdas vacías o iguales).';
            }
        }

        if ($existingByEmail !== null && isset($provided['email'])) {
            $emailOwnerId = (int) $existingByEmail['id'];
            $documentOwnerId = $existingByDocument !== null ? (int) $existingByDocument['id'] : null;
            if ($documentOwnerId === null) {
                $errors[] = 'Ya existe un empleado con este correo.';
            } elseif ($emailOwnerId !== $documentOwnerId) {
                $errors[] = 'Este correo ya pertenece a otro empleado.';
            }
        } elseif ($existingByEmail !== null && ! $isUpdate) {
            $errors[] = 'Ya existe un empleado con este correo.';
        }

        $status = $errors !== [] ? 'error' : ($warnings !== [] ? 'warning' : 'ok');

        $displayName = $isUpdate && $firstNames === '' && $lastNamePaternal === '' && $lastNameMaternal === ''
            ? trim(($existingByDocument['first_names'] ?? '').' '.($existingByDocument['last_name_paternal'] ?? '').' '.($existingByDocument['last_name_maternal'] ?? ''))
            : trim($firstNames.' '.$lastNamePaternal.' '.$lastNameMaternal);
        $displayEmail = $email !== '' ? $email : (string) ($existingByDocument['email'] ?? '');
        $displayTitle = $jobTitle !== '' ? $jobTitle : (string) ($existingByDocument['job_title'] ?? '');

        $hasDisabilityProvided = isset($provided['has_disability']);
        $hasDisability = $this->parseBoolean($values['has_disability']);

        return [
            'line' => $line,
            'status' => $status,
            'errors' => $errors,
            'warnings' => $warnings,
            'name' => $displayName,
            'document' => trim(($documentType ?? $values['document_type']).' '.$documentNumber),
            'email' => $displayEmail,
            'job_title' => $displayTitle,
            'payload' => $status === 'error' ? null : [
                'employee_id' => $existingByDocument !== null ? $existingByDocument['id'] : null,
                'provided' => array_keys($provided),
                'document_type' => $documentType,
                'document_number' => $documentNumber,
                'last_name_paternal' => $lastNamePaternal,
                'last_name_maternal' => $lastNameMaternal,
                'first_names' => $firstNames,
                'sex' => $sex?->value,
                'birth_date' => $birthDate,
                'collaborator_type_name' => $collaboratorType !== '' ? $collaboratorType : null,
                'create_collaborator_type' => $createsCollaboratorType,
                'job_title_name' => $jobTitle !== '' ? $jobTitle : null,
                'create_job_title' => $createsJobTitle,
                'email' => $email !== '' ? $email : $displayEmail,
                'nationality' => $nationality !== '' ? $nationality : null,
                'blood_group' => $bloodGroup?->value,
                'birth_department' => $this->nullable($values['birth_department']),
                'birth_city' => $this->nullable($values['birth_city']),
                'emergency_phone' => $this->nullable($values['emergency_phone']),
                'emergency_contact' => $this->nullable($values['emergency_contact']),
                'has_disability' => $hasDisabilityProvided ? ($hasDisability ?? false) : ($isUpdate ? null : false),
                'document_issue_department' => $this->nullable($values['document_issue_department']),
                'document_issue_city' => $this->nullable($values['document_issue_city']),
                'document_issued_at' => $issuedAt,
                'same_cost_center' => $this->parseBoolean($values['same_cost_center']),
                'phone' => $this->nullable($values['phone'] ?? ''),
                'residence_city' => $this->nullable($values['residence_city'] ?? ''),
                'address' => $this->nullable($values['address'] ?? ''),
                'education' => $this->nullable($values['education'] ?? ''),
                'marital_status' => $this->nullable($values['marital_status'] ?? ''),
                'children_count' => $this->nullableInt($values['children_count'] ?? ''),
                'engagement_type' => $this->nullable($values['engagement_type'] ?? ''),
                'contributor_type' => $this->nullable($values['contributor_type'] ?? ''),
                'labor_contract_type' => $this->nullable($values['labor_contract_type'] ?? ''),
                'hired_on' => $this->optionalDate($values['hired_on'] ?? ''),
                'labor_contract_ends_on' => $this->optionalDate($values['labor_contract_ends_on'] ?? ''),
                'left_on' => $this->optionalDate($values['left_on'] ?? ''),
                'is_active' => $employmentActive,
                'eps_code' => $this->nullable($values['eps_code'] ?? ''),
                'eps_name' => $this->nullable($values['eps_name'] ?? ''),
                'afp_code' => $this->nullable($values['afp_code'] ?? ''),
                'afp_name' => $this->nullable($values['afp_name'] ?? ''),
                'compensation_fund' => $this->nullable($values['compensation_fund'] ?? ''),
                'arl_name' => $this->nullable($values['arl_name'] ?? ''),
                'arl_risk_level' => $this->nullable($values['arl_risk_level'] ?? ''),
            ],
        ];
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, true>
     */
    private function providedKeys(array $values): array
    {
        $provided = [];
        foreach ($values as $key => $value) {
            if (in_array($key, EmployeeExcelSchema::assignmentKeys(), true) || $key === 'age') {
                continue;
            }
            if (trim((string) $value) !== '') {
                $provided[$key] = true;
            }
        }

        return $provided;
    }

    /**
     * @param  array<string, string>  $values
     * @param  array<string, true>  $provided
     * @param  array{id: int, email: string, job_title: string, phone: ?string, first_names: string, last_name_paternal: string, last_name_maternal: string, is_active?: bool}  $existing
     * @return list<string>
     */
    private function updateChangeLabels(array $values, array $provided, array $existing, string $jobTitle, ?bool $employmentActive): array
    {
        $labels = [];
        $map = [
            'first_names' => 'nombres',
            'last_name_paternal' => 'apellido paterno',
            'last_name_maternal' => 'apellido materno',
            'email' => 'correo',
            'phone' => 'teléfono',
            'nationality' => 'nacionalidad',
            'eps_name' => 'EPS',
            'afp_name' => 'AFP',
            'address' => 'dirección',
        ];

        foreach ($map as $key => $label) {
            if (! isset($provided[$key]) || ! array_key_exists($key, $existing)) {
                continue;
            }
            $incoming = $key === 'email'
                ? mb_strtolower(trim($values[$key]))
                : trim($values[$key]);
            $current = $key === 'email'
                ? mb_strtolower(trim((string) ($existing[$key] ?? '')))
                : trim((string) ($existing[$key] ?? ''));
            if ($incoming !== $current) {
                $labels[] = $label;
            }
        }

        if (isset($provided['job_title'])) {
            $previousTitle = (string) ($existing['job_title'] ?? '');
            if (mb_strtolower($jobTitle) !== mb_strtolower($previousTitle)) {
                $labels[] = 'cargo («'.$previousTitle.'» → «'.$jobTitle.'»)';
            }
        }

        if ($employmentActive !== null && array_key_exists('is_active', $existing)) {
            $current = (bool) $existing['is_active'];
            if ($employmentActive !== $current) {
                $labels[] = $employmentActive ? 'estado (retiro → activo)' : 'estado (activo → retiro)';
            }
        }

        return $labels;
    }

    /** @param list<array<string, mixed>> $rows */
    private function flagInternalDuplicates(array &$rows): void
    {
        $documents = [];
        $emails = [];

        foreach ($rows as $index => $row) {
            $payload = $row['payload'] ?? null;
            if (! is_array($payload)) {
                continue;
            }

            $doc = (string) $payload['document_number'];
            $email = (string) $payload['email'];

            if (isset($documents[$doc])) {
                $rows[$index]['errors'][] = 'Documento duplicado en la fila '.$documents[$doc].'.';
                $rows[$index]['status'] = 'error';
                $rows[$index]['payload'] = null;
            } else {
                $documents[$doc] = $row['line'];
            }

            if (isset($emails[$email])) {
                $rows[$index]['errors'][] = 'Correo duplicado en la fila '.$emails[$email].'.';
                $rows[$index]['status'] = 'error';
                $rows[$index]['payload'] = null;
            } else {
                $emails[$email] = $row['line'];
            }
        }
    }

    /**
     * @return array{titles: array<string, true>, types: array<string, true>, documents: array<string, array{id: int, email: string, job_title: string, phone: ?string, first_names: string, last_name_paternal: string, last_name_maternal: string, is_active: bool}>, emails: array<string, array{id: int}>, document_types: array<string, string>}
     */
    private function companyLookup(int $companyId): array
    {
        $documentTypes = [];
        foreach (IdentityDocumentType::query()->active()->get(['code', 'name']) as $type) {
            $documentTypes[mb_strtolower($type->code)] = $type->code;
            $documentTypes[mb_strtolower($type->name)] = $type->code;
        }

        $employees = Employee::query()
            ->where('security_company_id', $companyId)
            ->with('jobTitle:id,name')
            ->get([
                'id',
                'document_number',
                'email',
                'job_title_id',
                'phone',
                'first_names',
                'last_name_paternal',
                'last_name_maternal',
                'nationality',
                'eps_name',
                'afp_name',
                'address',
                'is_active',
            ]);

        $documents = [];
        $emails = [];
        foreach ($employees as $employee) {
            $documents[(string) $employee->document_number] = [
                'id' => $employee->id,
                'email' => mb_strtolower((string) $employee->email),
                'job_title' => (string) ($employee->jobTitle?->name ?? ''),
                'phone' => $employee->phone !== null ? (string) $employee->phone : null,
                'first_names' => (string) $employee->first_names,
                'last_name_paternal' => (string) $employee->last_name_paternal,
                'last_name_maternal' => (string) $employee->last_name_maternal,
                'nationality' => (string) ($employee->nationality ?? ''),
                'eps_name' => $employee->eps_name !== null ? (string) $employee->eps_name : null,
                'afp_name' => $employee->afp_name !== null ? (string) $employee->afp_name : null,
                'address' => $employee->address !== null ? (string) $employee->address : null,
                'is_active' => (bool) $employee->is_active,
            ];
            $emails[mb_strtolower((string) $employee->email)] = [
                'id' => $employee->id,
            ];
        }

        return [
            'titles' => CompanyJobTitle::query()
                ->where('security_company_id', $companyId)
                ->pluck('name')
                ->mapWithKeys(fn (string $name): array => [mb_strtolower($name) => true])
                ->all(),
            'types' => CompanyCollaboratorType::query()
                ->where('security_company_id', $companyId)
                ->pluck('name')
                ->mapWithKeys(fn (string $name): array => [mb_strtolower($name) => true])
                ->all(),
            'documents' => $documents,
            'emails' => $emails,
            'document_types' => $documentTypes,
        ];
    }

    private function cellString(Cell $cell, string $key): string
    {
        if (in_array($key, ['birth_date', 'document_issued_at', 'hired_on', 'labor_contract_ends_on', 'left_on'], true)) {
            $value = $cell->getValue();
            if (is_numeric($value) && ExcelDate::isDateTime($cell)) {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            }
        }

        if ($key === 'document_number') {
            $value = $cell->getValue();
            if (is_numeric($value)) {
                $asFloat = (float) $value;
                if (abs($asFloat - round($asFloat)) < 0.0001 && $asFloat < 1e15) {
                    return (string) (int) round($asFloat);
                }
            }
        }

        return trim((string) $cell->getFormattedValue());
    }

    private function parseDateString(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            return $raw;
        }

        foreach (['d-m-Y', 'd/m/Y', 'd-m-y', 'd/m/y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $raw);
                if ($date !== false && $date->format($format) === $raw) {
                    return $date->format('Y-m-d');
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    private function parseBoolean(string $raw): ?bool
    {
        $value = mb_strtolower(trim($raw));
        if ($value === '') {
            return null;
        }

        return match ($value) {
            'si', 'sí', 'yes', '1', 'true' => true,
            'no', '0', 'false' => false,
            default => null,
        };
    }

    private function parseEmploymentStatus(string $raw): ?bool
    {
        $value = mb_strtolower(trim($raw));
        if ($value === '') {
            return null;
        }

        return match ($value) {
            'activo', 'activa' => true,
            'inactivo', 'inactiva', 'retiro', 'retirado', 'retirada' => false,
            default => null,
        };
    }

    private function nullable(string $raw): ?string
    {
        $raw = trim($raw);

        return $raw === '' ? null : $raw;
    }

    private function nullableInt(string $raw): ?int
    {
        $raw = trim($raw);
        if ($raw === '' || ! is_numeric($raw)) {
            return null;
        }

        return (int) $raw;
    }

    private function optionalDate(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        return $this->parseDateString($raw);
    }

    /** @param array<string, string> $values */
    private function isEmptyRow(array $values): bool
    {
        foreach ($values as $value) {
            if (trim($value) !== '') {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    private function splitRow(string $line): array
    {
        if (str_contains($line, "\t")) {
            return array_map(trim(...), explode("\t", $line));
        }

        return array_map(trim(...), str_getcsv($line, ';'));
    }
}
