<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SubdomainLoginIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_login_stays_on_zentra_admin(): void
    {
        $this->seedWithPilot();

        $this->post('/login', [
            'email' => 'admin@control-acceso.test',
            'password' => 'Admin123!',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticated();
        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_super_admin_login_ignores_off_host_intended_url(): void
    {
        $this->seedWithPilot();

        $this->withSession(['url.intended' => 'https://wcodex.cloud/index.php?p=dashboard'])
            ->post('/login', [
                'email' => 'admin@control-acceso.test',
                'password' => 'Admin123!',
            ])
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_wcodex_staff_email_cannot_authenticate_on_zentra(): void
    {
        $this->seedWithPilot();

        $this->from('/login')->post('/login', [
            'email' => 'superadmin@wcodex.local',
            'password' => 'WcodexLocal!2026',
        ])->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNull(User::query()->where('email', 'superadmin@wcodex.local')->first());
    }

    public function test_admin_path_does_not_redirect_to_wcodex(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }
}
