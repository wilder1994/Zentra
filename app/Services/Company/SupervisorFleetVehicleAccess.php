<?php

declare(strict_types=1);

namespace App\Services\Company;

use App\Enums\SupervisorFleetOwnerType;
use App\Models\SupervisorFleetVehicle;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class SupervisorFleetVehicleAccess
{
    /** @return Builder<SupervisorFleetVehicle> */
    public function visibleToSupervisor(User $user): Builder
    {
        $companyId = (int) $user->security_company_id;

        return SupervisorFleetVehicle::query()
            ->where('security_company_id', $companyId)
            ->where(function (Builder $query) use ($user, $companyId): void {
                $query->where(function (Builder $company) use ($companyId): void {
                    $company->where('owner_type', SupervisorFleetOwnerType::Company)
                        ->where('owner_id', $companyId);
                })->orWhere(function (Builder $own) use ($user): void {
                    $own->where('owner_type', SupervisorFleetOwnerType::User)
                        ->where('owner_id', $user->id);
                });
            });
    }

    public function supervisorCanUse(User $user, SupervisorFleetVehicle $vehicle): bool
    {
        if ((int) $vehicle->security_company_id !== (int) $user->security_company_id) {
            return false;
        }

        if ($vehicle->owner_type === SupervisorFleetOwnerType::Company) {
            return (int) $vehicle->owner_id === (int) $user->security_company_id;
        }

        return $vehicle->owner_type === SupervisorFleetOwnerType::User
            && (int) $vehicle->owner_id === (int) $user->id;
    }

    public function supervisorCanEdit(User $user, SupervisorFleetVehicle $vehicle): bool
    {
        return $this->supervisorCanUse($user, $vehicle);
    }

    public function adminCanManage(User $user, SupervisorFleetVehicle $vehicle): bool
    {
        return $user->can('company.supervision.view')
            && (int) $vehicle->security_company_id === (int) $user->security_company_id;
    }
}
