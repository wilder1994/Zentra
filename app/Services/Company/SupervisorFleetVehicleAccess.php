<?php

declare(strict_types=1);

namespace App\Services\Company;

use App\Enums\AccessGrantLevel;
use App\Enums\AccessGrantScope;
use App\Enums\SupervisorFleetOwnerType;
use App\Models\SupervisorFleetVehicle;
use App\Models\User;
use App\Support\Platform\ActingCompanyResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

final class SupervisorFleetVehicleAccess
{
    public function __construct(
        private readonly ActingCompanyResolver $actingCompany,
    ) {}

    /** @return Builder<SupervisorFleetVehicle> */
    public function visibleToSupervisor(User $user): Builder
    {
        $companyId = (int) $user->security_company_id;

        $query = SupervisorFleetVehicle::query()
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

        return $this->onlyOperational($query);
    }

    public function supervisorCanUse(User $user, SupervisorFleetVehicle $vehicle): bool
    {
        if ((int) $vehicle->security_company_id !== (int) $user->security_company_id) {
            return false;
        }

        if (! $this->isOperational($vehicle)) {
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
        $companyId = $this->actingCompany->id($user);

        return $user->can('company.supervision.view')
            && $companyId !== null
            && (int) $vehicle->security_company_id === $companyId;
    }

    public function canAssignOwner(User $user): bool
    {
        if ($user->hasRole('super-admin') || $user->hasRole('company-admin')) {
            return true;
        }

        $companyId = (int) $user->security_company_id;
        if ($companyId < 1) {
            return false;
        }

        $grant = $user->moduleGrants()
            ->where('scope', AccessGrantScope::Company->value)
            ->where('scope_id', $companyId)
            ->where('module', 'supervision')
            ->first();

        return $grant?->level === AccessGrantLevel::Manage;
    }

    /** @param  Builder<SupervisorFleetVehicle>  $query
     * @return Builder<SupervisorFleetVehicle>
     */
    private function onlyOperational(Builder $query): Builder
    {
        if (Schema::hasColumn('supervisor_fleet_vehicles', 'is_active')) {
            $query->where('is_active', true);
        }
        if (Schema::hasColumn('supervisor_fleet_vehicles', 'archived_at')) {
            $query->whereNull('archived_at');
        }

        return $query;
    }

    private function isOperational(SupervisorFleetVehicle $vehicle): bool
    {
        if (Schema::hasColumn('supervisor_fleet_vehicles', 'archived_at') && $vehicle->archived_at !== null) {
            return false;
        }
        if (Schema::hasColumn('supervisor_fleet_vehicles', 'is_active') && $vehicle->is_active === false) {
            return false;
        }

        return true;
    }
}
