<?php

declare(strict_types=1);

namespace App\Services\Company;

use App\Models\Employee;
use App\Models\EmployeeChange;

final class RecordEmployeeChangeService
{
    public function record(Employee $employee, string $action, string $body, ?string $observations = null): EmployeeChange
    {
        $note = is_string($observations) ? trim($observations) : '';

        return EmployeeChange::query()->create([
            'employee_id' => $employee->id,
            'security_company_id' => $employee->security_company_id,
            'actor_user_id' => auth()->id(),
            'action' => $action,
            'body' => $body,
            'observations' => $note !== '' ? $note : null,
        ]);
    }
}
