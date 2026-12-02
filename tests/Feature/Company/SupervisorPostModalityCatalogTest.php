<?php

declare(strict_types=1);

namespace Tests\Feature\Company;

use App\Models\Client;
use App\Models\SupervisorPost;
use App\Models\SupervisorPostModality;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SupervisorPostModalityCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_can_add_custom_hours_and_assign_to_post(): void
    {
        $this->seedWithPilot();
        $user = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();
        $companyId = (int) $user->security_company_id;

        $this->actingAs($user)
            ->post(route('company.supervision-post-modalities.store'), [
                'hours' => 9,
                'name' => 'Pedido cliente',
                'is_active' => 1,
            ])
            ->assertRedirect(route('company.supervision-post-modalities.index'));

        $this->assertDatabaseHas('supervisor_post_modalities', [
            'security_company_id' => $companyId,
            'hours' => 9,
            'name' => 'Pedido cliente',
        ]);

        $client = Client::query()->where('slug', 'palmas-del-ingenio')->firstOrFail();
        $installation = $client->installations()->firstOrFail();

        $this->actingAs($user)->post(route('company.clients.posts.store', $client), [
            'installation_id' => $installation->id,
            'name' => 'Puesto 9h',
            'modality' => 9,
            'vista' => 'sitio',
        ])->assertRedirect(route('company.clients.show', [$client, 'vista' => 'sitio']));

        $post = SupervisorPost::query()
            ->where('client_id', $client->id)
            ->where('name', 'Puesto 9h')
            ->firstOrFail();
        $this->assertSame(9, $post->modality);
        $this->assertStringContainsString('9 h', $post->modalityLabel());
    }

    public function test_settings_lists_seeded_modalities(): void
    {
        $this->seedWithPilot();
        $user = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();

        $this->actingAs($user)
            ->get(route('company.settings.hub.panel', 'modalidades'))
            ->assertOk()
            ->assertSee('8 h')
            ->assertSee('12 h')
            ->assertSee('24 h')
            ->assertSee('list="modality-descriptions"', false);

        $this->assertSame(
            3,
            SupervisorPostModality::query()
                ->where('security_company_id', $user->security_company_id)
                ->count()
        );
    }

    public function test_same_hours_are_allowed_when_the_description_changes(): void
    {
        $this->seedWithPilot();
        $user = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();

        $this->actingAs($user)
            ->post(route('company.supervision-post-modalities.store'), [
                'hours' => 12,
                'name' => 'Diurno',
                'is_active' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($user)
            ->post(route('company.supervision-post-modalities.store'), [
                'hours' => 8,
                'name' => 'Diurno',
                'is_active' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($user)
            ->from(route('company.supervision-post-modalities.index'))
            ->post(route('company.supervision-post-modalities.store'), [
                'hours' => 12,
                'name' => ' diurno ',
                'is_active' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('name');

        $this->assertSame(
            2,
            SupervisorPostModality::query()
                ->where('security_company_id', $user->security_company_id)
                ->where('name_key', 'diurno')
                ->count()
        );

        $day = SupervisorPostModality::query()
            ->where('security_company_id', $user->security_company_id)
            ->where('hours', 12)
            ->where('name_key', 'diurno')
            ->firstOrFail();
        $plain = SupervisorPostModality::query()
            ->where('security_company_id', $user->security_company_id)
            ->where('hours', 12)
            ->where('name_key', '')
            ->firstOrFail();

        $client = Client::query()->where('slug', 'palmas-del-ingenio')->firstOrFail();
        $installation = $client->installations()->firstOrFail();

        $this->actingAs($user)->post(route('company.clients.posts.store', $client), [
            'installation_id' => $installation->id,
            'name' => 'Puesto diurno',
            'modality_id' => $day->id,
            'vista' => 'sitio',
        ])->assertRedirect();

        $post = SupervisorPost::query()->where('name', 'Puesto diurno')->firstOrFail();
        $this->assertSame($day->id, (int) $post->supervisor_post_modality_id);
        $this->assertSame(12, $post->modality);
        $this->assertSame('12 h · Diurno', $post->modalityLabel());

        $this->actingAs($user)
            ->get(route('company.installations.show', $installation))
            ->assertOk()
            ->assertSee('Editar puesto')
            ->assertSee('name="modality_id"', false)
            ->assertSee('Buscar por cédula o nombre')
            ->assertSee('value="'.$day->id.'"', false)
            ->assertSee('value="'.$plain->id.'"', false);

        $this->actingAs($user)
            ->get(route('company.settings.hub.panel', 'modalidades'))
            ->assertOk()
            ->assertSee('list="modality-descriptions"', false)
            ->assertSee('Diurno');
    }
}
