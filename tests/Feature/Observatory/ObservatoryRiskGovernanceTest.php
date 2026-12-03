<?php

declare(strict_types=1);

namespace Tests\Feature\Observatory;

use App\Enums\ObservatoryEventStatus;
use App\Models\Client;
use App\Models\Installation;
use App\Models\ObservatoryCrimeType;
use App\Models\ObservatoryReport;
use App\Models\ObservatoryReportType;
use App\Models\RiskModelAuditLog;
use App\Models\RiskModelParameter;
use App\Models\User;
use App\Services\Observatory\BuildInstallationRiskService;
use App\Services\Observatory\EnsureObservatoryReportTypesService;
use App\Services\Observatory\ManageObservatoryCrimeFiguresService;
use App\Support\Observatory\RiskCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ObservatoryRiskGovernanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_parameters_and_a_catalog_writes_the_previous_and_next_values(): void
    {
        $this->seedWithPilot();
        $client = Client::query()->where('slug', 'palmas-del-ingenio')->firstOrFail();
        $company = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();
        $parameters = RiskModelParameter::forCompany((int) $client->security_company_id);

        $this->actingAs($company)
            ->from(route('company.observatory.types.index', ['seccion' => 'motor']))
            ->put(route('company.observatory.risk.update'), [
                'alpha_percent' => 40,
                'gamma_percent' => $parameters->gamma_percent,
                'half_life_days' => $parameters->half_life_days,
                'report_points_for_full' => $parameters->report_points_for_full,
                'threshold_low' => $parameters->threshold_low,
                'threshold_medium' => $parameters->threshold_medium,
                'threshold_high' => $parameters->threshold_high,
                'threshold_critical' => $parameters->threshold_critical,
                'color_low' => $parameters->color_low,
                'color_medium' => $parameters->color_medium,
                'color_high' => $parameters->color_high,
                'color_critical' => $parameters->color_critical,
                'closed_report_percent' => 100,
                'last_reviewed_on' => '2026-12-02',
                'next_review_on' => '2027-06-02',
                'treatment_inferior' => $parameters->treatment_inferior,
                'treatment_low' => $parameters->treatment_low,
                'treatment_medium' => $parameters->treatment_medium,
                'treatment_high' => $parameters->treatment_high,
                'treatment_critical' => $parameters->treatment_critical,
                'alerts_enabled' => '1',
            ])
            ->assertRedirect();

        $log = RiskModelAuditLog::query()->where('scope', 'parameters')->firstOrFail();
        $this->assertSame((int) $company->id, (int) $log->user_id);
        $this->assertSame('parameters', $log->target_key);
        $this->assertSame(55, $log->old_values['alpha_percent']);
        $this->assertSame(40, $log->new_values['alpha_percent']);

        app(ManageObservatoryCrimeFiguresService::class)->types((int) $client->security_company_id);
        $crime = ObservatoryCrimeType::query()->where('slug', 'hurtos')->firstOrFail();

        $this->actingAs($company)
            ->put(route('company.observatory.crimes.update', $crime), [
                'name' => $crime->name,
                'color' => $crime->color,
                'impacto' => 4,
                'probabilidad' => (int) $crime->probabilidad,
                'is_active' => '1',
            ])
            ->assertRedirect();

        $catalog = RiskModelAuditLog::query()->where('scope', 'crime_catalog')->latest('id')->firstOrFail();
        $this->assertSame(5, $catalog->old_values['impacto']);
        $this->assertSame(4, $catalog->new_values['impacto']);

        $this->actingAs($company)
            ->get(route('company.settings.hub.panel', ['catalog' => 'riesgo-observatorio', 'seccion' => 'motor']))
            ->assertOk()
            ->assertSee('Última revisión', false)
            ->assertSee('Historial', false)
            ->assertSee('Historial de cambios', false)
            ->assertSee('Peso de la comuna (α): 55 % → 40 %', false)
            ->assertSee('Delito Hurtos', false)
            ->assertSee('Impacto: 5 → 4', false)
            ->assertDontSee('crime_type:', false)
            ->assertSee('Parámetros del motor', false)
            ->assertSee('Banda inferior opcional', false);
    }

    public function test_a_closed_folio_keeps_its_score_until_the_factor_drops(): void
    {
        $this->seedWithPilot();
        $client = Client::query()->where('slug', 'palmas-del-ingenio')->firstOrFail();
        app(EnsureObservatoryReportTypesService::class)->execute($client);
        $type = ObservatoryReportType::query()
            ->where('security_company_id', $client->security_company_id)
            ->where('slug', 'hurto')
            ->firstOrFail();
        $type->update(['impacto' => 5, 'urgencia' => 5]);

        $site = Installation::query()->create([
            'client_id' => $client->id,
            'name' => 'IE Folio Cerrado',
            'installation_profile_id' => $this->installationProfileId(),
            'dane_code' => '176001009902',
            'is_client_site' => false,
            'is_active' => true,
            'city' => 'Cali',
        ]);

        $this->post(route('observatory.public.store', $client->slug), [
            'installation_id' => $site->id,
            'kind' => 'hurto',
            'body' => 'Hurto de prueba para el factor de folio cerrado.',
            'is_anonymous' => '1',
            'reporter_role' => 'padre',
        ])->assertRedirect();

        $companyId = (int) $client->security_company_id;
        $risk = app(BuildInstallationRiskService::class);
        $open = $risk->execute($companyId, (int) $client->id, [(int) $site->id])['rows'][0];
        $this->assertSame(25.0, $open['r_installation']);
        $this->assertSame(11.3, $open['r_final']);

        $report = ObservatoryReport::query()->where('installation_id', $site->id)->firstOrFail();
        $report->event?->update(['status' => ObservatoryEventStatus::Cerrado]);
        RiskCache::bump($companyId);

        $closed = $risk->execute($companyId, (int) $client->id, [(int) $site->id])['rows'][0];
        $this->assertSame(25.0, $closed['r_installation']);
        $this->assertSame(11.3, $closed['r_final']);

        RiskModelParameter::forCompany($companyId)->update(['closed_report_factor' => 0.5]);
        RiskCache::bump($companyId);

        $attenuated = $risk->execute($companyId, (int) $client->id, [(int) $site->id])['rows'][0];
        $this->assertSame(12.5, $attenuated['r_installation']);
        $this->assertSame(5.6, $attenuated['r_final']);

        $row = $risk->reportLog($companyId)[0];
        $this->assertSame(5.0, $row['aporte']);
        $this->assertTrue($row['folio_closed']);
        $this->assertSame(0.5, $row['closed_factor']);

        $company = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();
        $this->actingAs($company)
            ->get(route('company.settings.hub.panel', ['catalog' => 'riesgo-observatorio', 'seccion' => 'log']))
            ->assertOk()
            ->assertSee('Cerrado · factor 50%', false);

        $this->actingAs($company)
            ->get(route('company.observatory.events.index', ['installation_id' => $site->id]))
            ->assertOk()
            ->assertSee('Banda inferior opcional', false);
    }
};
