<?php

declare(strict_types=1);

namespace Tests\Feature\Company;

use App\Models\SupervisorFleetVehicle;
use App\Models\User;
use App\Services\Company\SupervisorFleetVehicleAccess;
use App\Support\Platform\SupportCompanyContext;
use Tests\TestCase;

final class SupervisorFleetVehicleAccessTest extends TestCase
{
    public function test_support_admin_can_manage_only_vehicles_of_the_active_support_company(): void
    {
        $admin = $this->userWithSupervisionAccess(superAdmin: true);
        $access = app(SupervisorFleetVehicleAccess::class);
        $vehicle = new SupervisorFleetVehicle(['security_company_id' => 12]);

        $this->assertFalse($access->adminCanManage($admin, $vehicle));

        session()->put(SupportCompanyContext::SESSION_KEY, 12);

        $this->assertTrue($access->adminCanManage($admin, $vehicle));
        $this->assertFalse($access->adminCanManage($admin, new SupervisorFleetVehicle(['security_company_id' => 13])));
        $this->assertFalse($access->adminCanManage($this->userWithSupervisionAccess(superAdmin: true, allowed: false), $vehicle));
    }

    public function test_company_admin_remains_scoped_to_their_own_company(): void
    {
        $admin = $this->userWithSupervisionAccess(superAdmin: false);
        $admin->security_company_id = 12;

        session()->put(SupportCompanyContext::SESSION_KEY, 13);

        $access = app(SupervisorFleetVehicleAccess::class);

        $this->assertTrue($access->adminCanManage($admin, new SupervisorFleetVehicle(['security_company_id' => 12])));
        $this->assertFalse($access->adminCanManage($admin, new SupervisorFleetVehicle(['security_company_id' => 13])));
    }

    private function userWithSupervisionAccess(bool $superAdmin, bool $allowed = true): User
    {
        $user = $this->getMockBuilder(User::class)->onlyMethods(['hasRole', 'can'])->getMock();
        $user->method('hasRole')->with('super-admin')->willReturn($superAdmin);
        $user->method('can')->with('company.supervision.view')->willReturn($allowed);

        return $user;
    }
}
