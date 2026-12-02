<?php

declare(strict_types=1);

namespace Tests\Feature\Observatory;

use App\Models\Client;
use App\Models\Installation;
use App\Models\InstallationRiskAlert;
use App\Models\ObservatoryReportType;
use App\Models\RiskModelParameter;
use App\Models\User;
use App\Services\Observatory\BuildInstallationRiskService;
use App\Services\Observatory\EnsureObservatoryReportTypesService;
use App\Support\Observatory\RiskCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ObservatoryRiskAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_first_high_band_alerts_once_and_a_paused_switch_does_not_replay_old_changes(): void
    {
        $this->seedWithPilot();
        $client = Client::query()->where('slug', 'palmas-del-ingenio')->firstOrFail();
        $companyId = (int) $client->security_company_id;
        app(EnsureObservatoryReportTypesService::class)->execute($client);
        ObservatoryReportType::query()
            ->where('security_company_id', $companyId)
            ->where('slug', 'hurto')
            ->firstOrFail()
            ->update(['impacto' => 5, 'urgencia' => 5]);

        $site = Installation::query()->create([
            'client_id' => $client->id,
            'name' => 'IE Alerta',
            'installation_profile_id' => $this->installationProfileId(),
            'dane_code' => '176001009903',
            'is_client_site' => false,
            'is_active' => true,
            'city' => 'Cali',
            'critical_schedule' => 'diurno',
            'risk_context_notes' => 'Porterías con exposición a la calle',
        ]);

        $this->post(route('observatory.public.store', $client->slug), [
            'installation_id' => $site->id,
            'kind' => 'hurto',
            'body' => 'Hurto de prueba para la alerta de banda alta.',
            'is_anonymous' => '1',
            'reporter_role' => 'padre',
        ])->assertRedirect();

        $this->assertSame(0, InstallationRiskAlert::query()->count());
        $site->update(['last_risk_band' => null]);

        $parameters = RiskModelParameter::forCompany($companyId);
        $parameters->update([
            'threshold_low' => 0,
            'threshold_medium' => 5,
            'threshold_high' => 10,
            'threshold_critical' => 80,
        ]);
        RiskCache::bump($companyId);

        $risk = app(BuildInstallationRiskService::class);
        $risk->execute($companyId, (int) $client->id, [(int) $site->id]);
        $risk->execute($companyId, (int) $client->id, [(int) $site->id]);

        $this->assertSame(1, InstallationRiskAlert::query()->count());
        $alert = InstallationRiskAlert::query()->firstOrFail();
        $this->assertNull($alert->previous_band);
        $this->assertSame('ALTO', $alert->new_band);
        $this->assertSame('recalculo', $alert->trigger_source);
        $this->assertSame('ALTO', $site->refresh()->last_risk_band);

        $company = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();
        $this->actingAs($company)
            ->post(route('company.observatory.risk-alerts.acknowledge', $alert))
            ->assertRedirect();
        $alert->refresh();
        $this->assertSame((int) $company->id, (int) $alert->acknowledged_by);
        $this->assertNotNull($alert->acknowledged_at);

        $parameters->update(['alerts_enabled' => false, 'threshold_critical' => 10]);
        RiskCache::bump($companyId);
        $risk->execute($companyId, (int) $client->id, [(int) $site->id], 'parametros');

        $this->assertSame(1, InstallationRiskAlert::query()->count());
        $this->assertSame('CRITICO', $site->refresh()->last_risk_band);

        $parameters->update(['alerts_enabled' => true]);
        RiskCache::bump($companyId);
        $risk->execute($companyId, (int) $client->id, [(int) $site->id]);

        $this->assertSame(1, InstallationRiskAlert::query()->count());

        $this->actingAs($company)
            ->get(route('company.observatory.events.index', ['installation_id' => $site->id]))
            ->assertOk()
            ->assertSee('Diurno', false)
            ->assertSee('Porterías con exposición a la calle', false)
            ->assertSee('Sin comuna / sin geolocalización', false);
    }
};
