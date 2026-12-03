<?php

declare(strict_types=1);

namespace Tests\Feature\Company;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CompanySettingsObservatoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_opens_keys_and_risk_from_settings(): void
    {
        $this->seedWithPilot();
        $admin = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();

        $this->actingAs($admin)->get(route('company.settings.hub'))
            ->assertOk()
            ->assertSee('API keys', false)
            ->assertSee('Motor de riesgos', false);

        $this->actingAs($admin)->get(route('company.settings.integrations.index'))
            ->assertOk()
            ->assertSee('API keys de la empresa', false);

        $this->actingAs($admin)->get(route('company.settings.risk.index'))
            ->assertOk()
            ->assertSee('Umbrales y pesos', false)
            ->assertDontSee('settings-hub-stage', false);

        $this->actingAs($admin)->get(route('company.settings.hub.panel', 'integraciones'))
            ->assertOk()
            ->assertSee('API keys de la empresa', false)
            ->assertSee('Manual de API Key', false)
            ->assertSee('POST /api/observatory/events', false);

        $this->actingAs($admin)->get(route('company.settings.hub.panel', 'riesgo-observatorio'))
            ->assertOk()
            ->assertSee('Umbrales y pesos', false)
            ->assertSee('Cifras por comuna', false);

        $this->actingAs($admin)->get(route('company.settings.hub.panel', ['catalog' => 'riesgo-observatorio', 'seccion' => 'motor']))
            ->assertOk()
            ->assertSee('Umbrales y pesos', false)
            ->assertSee('ALPHA_COMUNA', false);

        $this->actingAs($admin)->get(route('company.observatory.events.index'))
            ->assertOk()
            ->assertDontSee(route('company.observatory.types.index'), false);
    }

    public function test_observatory_operator_cannot_change_risk_parameters(): void
    {
        $this->seedWithPilot();
        $admin = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();
        $admin->revokePermissionTo('company.settings.manage');

        $this->actingAs($admin)
            ->put(route('company.observatory.risk.update'), [])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('company.settings.integrations.store'), ['name' => 'No debe'])
            ->assertForbidden();
    }
}
