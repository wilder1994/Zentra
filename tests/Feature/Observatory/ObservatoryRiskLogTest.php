<?php

declare(strict_types=1);

namespace Tests\Feature\Observatory;

use App\Enums\ObservatoryEventStatus;
use App\Models\Client;
use App\Models\Installation;
use App\Models\ObservatoryReport;
use App\Models\ObservatoryReportType;
use App\Models\User;
use App\Services\Observatory\EnsureObservatoryReportTypesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ObservatoryRiskLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_log_pages_twenty_and_clear_keeps_only_the_section(): void
    {
        $this->seedWithPilot();
        $client = Client::query()->where('slug', 'palmas-del-ingenio')->firstOrFail();
        app(EnsureObservatoryReportTypesService::class)->execute($client);
        $companyId = (int) $client->security_company_id;
        ObservatoryReportType::query()
            ->where('security_company_id', $companyId)
            ->where('slug', 'hurto')
            ->firstOrFail()
            ->update(['impacto' => 5, 'urgencia' => 5]);

        $hurto = $this->site($client, 'IE Log Hurto', '176001009911');
        $otro = $this->site($client, 'IE Log Otro', '176001009912');
        $this->report($client, $hurto, 'hurto', 'Hurto de prueba para el log paginado de riesgos.');
        $this->report($client, $otro, 'otro', 'Otro hecho de prueba para el log paginado de riesgos.');

        $company = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();
        $clear = \App\Support\Company\SettingsCatalog::observatoryRisk(['seccion' => 'log']);
        $screen = route('company.settings.hub.panel', ['catalog' => 'riesgo-observatorio']);

        $this->actingAs($company)
            ->get($screen.'?'.http_build_query(['seccion' => 'log']))
            ->assertOk()
            ->assertSee('IE Log Hurto', false)
            ->assertSee('IE Log Otro', false)
            ->assertSee('20 por página', false)
            ->assertSee('Ayuda', false)
            ->assertSee('← Volver', false)
            ->assertSee('Log de reportes', false)
            ->assertDontSee('Catálogo de delitos', false)
            ->assertSee('href="'.e($clear).'"', false)
            ->assertSee('@input="queue()"', false)
            ->assertViewHas('reportLog', fn ($log): bool => $log->perPage() === 20 && $log->first()['site'] === 'IE Log Otro');

        $this->actingAs($company)
            ->get(route('company.observatory.types.index', ['seccion' => 'log', 'q' => 'Log Hurto', 'fragment' => 1]))
            ->assertOk()
            ->assertSee('<td class="pad">IE Log Hurto</td>', false)
            ->assertDontSee('<td class="pad">IE Log Otro</td>', false)
            ->assertDontSee('fragment=', false)
            ->assertDontSee('Riesgos del Observatorio', false);

        $this->actingAs($company)
            ->get($screen.'?'.http_build_query(['seccion' => 'log', 'q' => 'Log Hurto']))
            ->assertOk()
            ->assertSee('<td class="pad">IE Log Hurto</td>', false)
            ->assertDontSee('<td class="pad">IE Log Otro</td>', false);

        $this->actingAs($company)
            ->get($screen.'?'.http_build_query(['seccion' => 'log', 'cell_band' => 'CRITICO']))
            ->assertOk()
            ->assertSee('<td class="pad">IE Log Hurto</td>', false)
            ->assertDontSee('<td class="pad">IE Log Otro</td>', false);

        $this->actingAs($company)
            ->get($screen.'?'.http_build_query(['seccion' => 'log', 'cell_band' => 'MEDIO']))
            ->assertOk()
            ->assertSee('<td class="pad">IE Log Otro</td>', false)
            ->assertDontSee('<td class="pad">IE Log Hurto</td>', false);

        $closed = ObservatoryReport::query()->where('installation_id', $hurto->id)->firstOrFail();
        $closed->event?->update(['status' => ObservatoryEventStatus::Cerrado]);

        $this->actingAs($company)
            ->get($screen.'?'.http_build_query([
                'seccion' => 'log',
                'q' => 'Log',
                'folio' => 'cerrado',
                'cell_band' => 'CRITICO',
            ]))
            ->assertOk()
            ->assertSee('<td class="pad">IE Log Hurto</td>', false)
            ->assertDontSee('<td class="pad">IE Log Otro</td>', false)
            ->assertSee('href="'.e($clear).'"', false);
    }

    private function site(Client $client, string $name, string $dane): Installation
    {
        return Installation::query()->create([
            'client_id' => $client->id,
            'name' => $name,
            'installation_profile_id' => $this->installationProfileId(),
            'dane_code' => $dane,
            'is_client_site' => false,
            'is_active' => true,
            'city' => 'Cali',
            'commune' => 'Comuna 09',
        ]);
    }

    private function report(Client $client, Installation $site, string $kind, string $body): void
    {
        $this->post(route('observatory.public.store', $client->slug), [
            'installation_id' => $site->id,
            'kind' => $kind,
            'body' => $body,
            'is_anonymous' => '1',
            'reporter_role' => 'padre',
        ])->assertRedirect();
    }
};
