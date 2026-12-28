<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\BloodGroup;
use App\Enums\SupervisorFleetOwnerType;
use App\Models\CompanyCollaboratorType;
use App\Models\CompanyJobTitle;
use App\Models\Employee;
use App\Models\SupervisorFleetVehicle;
use App\Models\SupervisorFleetVehicleDocument;
use App\Models\User;
use App\Services\Company\GrantEmployeeAccessService;
use App\Services\User\ParseAccessGrants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class SupervisorFleetVehicleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_intake_hides_other_users_personal_vehicles(): void
    {
        $this->seedWithPilot();
        $owner = $this->companySupervisor();
        $other = $this->companySupervisor('Ana', 'Pérez', '1199004401', 'ana.perez.4401');
        $companyId = (int) $owner->security_company_id;

        SupervisorFleetVehicle::query()->create([
            'security_company_id' => $companyId,
            'owner_type' => SupervisorFleetOwnerType::Company,
            'owner_id' => $companyId,
            'plate' => 'EMP001',
            'brand' => 'Yamaha',
        ]);
        SupervisorFleetVehicle::query()->create([
            'security_company_id' => $companyId,
            'registered_by_user_id' => $owner->id,
            'owner_type' => SupervisorFleetOwnerType::User,
            'owner_id' => $owner->id,
            'plate' => 'OWN001',
            'brand' => 'Honda',
        ]);
        SupervisorFleetVehicle::query()->create([
            'security_company_id' => $companyId,
            'registered_by_user_id' => $other->id,
            'owner_type' => SupervisorFleetOwnerType::User,
            'owner_id' => $other->id,
            'plate' => 'OTH001',
            'brand' => 'Suzuki',
        ]);

        $token = $this->loginCompanySupervisor();
        $plates = collect($this->withToken($token)->getJson('/api/supervision/intake')->assertOk()->json('vehicles'))
            ->pluck('plate')
            ->all();

        $this->assertContains('EMP001', $plates);
        $this->assertContains('OWN001', $plates);
        $this->assertNotContains('OTH001', $plates);
    }

    public function test_intake_warns_when_a_document_expires_within_thirty_days(): void
    {
        $this->seedWithPilot();
        $user = $this->companySupervisor();
        SupervisorFleetVehicle::query()->create([
            'security_company_id' => $user->security_company_id,
            'plate' => 'WRN001',
            'brand' => 'Yamaha',
            'soat_expires_at' => now()->addDays(10)->toDateString(),
            'technical_review_expires_at' => now()->addYear()->toDateString(),
        ]);

        $token = $this->loginCompanySupervisor();
        $vehicle = collect($this->withToken($token)->getJson('/api/supervision/intake')->json('vehicles'))
            ->firstWhere('plate', 'WRN001');

        $this->assertTrue($vehicle['documents']['alert']);
        $this->assertFalse($vehicle['documents']['blocked']);
        $this->assertStringContainsString('SOAT vence', (string) $vehicle['documents']['message']);
    }

    public function test_open_shift_is_blocked_when_vehicle_documents_are_expired(): void
    {
        $this->seedWithPilot();
        $user = $this->companySupervisor();
        $vehicle = SupervisorFleetVehicle::query()->create([
            'security_company_id' => $user->security_company_id,
            'plate' => 'EXP001',
            'brand' => 'Yamaha',
            'soat_expires_at' => now()->subDay()->toDateString(),
            'technical_review_expires_at' => now()->addYear()->toDateString(),
        ]);

        $token = $this->loginCompanySupervisor();
        $payload = $this->supervisorShiftOpenPayload([
            'vehicle_id' => $vehicle->id,
        ]);
        unset($payload['vehicle']);

        $this->withToken($token)
            ->post('/api/supervision/shifts/open', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['vehicle_id']);

        $message = (string) $this->withToken($token)
            ->post('/api/supervision/shifts/open', $payload)
            ->json('errors.vehicle_id.0');
        $this->assertStringContainsString('vencidos', $message);
        $this->assertStringContainsString('administrador', $message);
    }

    public function test_supervisor_can_upload_soat_pdf_for_own_vehicle(): void
    {
        Storage::fake('local');
        $this->seedWithPilot();
        $user = $this->companySupervisor();
        $vehicle = SupervisorFleetVehicle::query()->create([
            'security_company_id' => $user->security_company_id,
            'registered_by_user_id' => $user->id,
            'owner_type' => SupervisorFleetOwnerType::User,
            'owner_id' => $user->id,
            'plate' => 'PDF001',
            'brand' => 'Yamaha',
        ]);

        $token = $this->loginCompanySupervisor();
        $this->withToken($token)
            ->post('/api/supervision/vehicles/'.$vehicle->id.'/documents', [
                'kind' => 'soat',
                'expires_at' => now()->addYear()->toDateString(),
                'pdf' => UploadedFile::fake()->create('soat.pdf', 80, 'application/pdf'),
            ])
            ->assertOk()
            ->assertJsonPath('vehicle.has_soat_pdf', true);

        $this->assertTrue(
            SupervisorFleetVehicleDocument::query()
                ->where('supervisor_fleet_vehicle_id', $vehicle->id)
                ->where('kind', 'soat')
                ->whereNotNull('pdf_path')
                ->exists()
        );
        $this->assertSame(now()->addYear()->toDateString(), $vehicle->fresh()->soat_expires_at?->toDateString());
    }

    public function test_company_admin_sees_vehicle_registry_and_expiry_alerts(): void
    {
        $this->seedWithPilot();
        $admin = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();
        SupervisorFleetVehicle::query()->create([
            'security_company_id' => $admin->security_company_id,
            'plate' => 'ADM001',
            'brand' => 'Yamaha',
            'soat_expires_at' => now()->subDays(2)->toDateString(),
            'technical_review_expires_at' => now()->addDays(5)->toDateString(),
        ]);

        SupervisorFleetVehicle::query()->create([
            'security_company_id' => $admin->security_company_id,
            'plate' => 'ZZZ999',
            'brand' => 'Honda',
            'soat_expires_at' => now()->addYear()->toDateString(),
            'technical_review_expires_at' => now()->addYear()->toDateString(),
        ]);

        $this->actingAs($admin)
            ->get(route('company.supervision.vehicles.index'))
            ->assertOk()
            ->assertSee('Registro de vehículos')
            ->assertSee('ADM001')
            ->assertSee('Documentos vencidos')
            ->assertSee('Alta de vehículo')
            ->assertSee('Filtros')
            ->assertSee('Archivados')
            ->assertSee('Buscar placa, dueño, fecha, estado')
            ->assertSee('Modelo')
            ->assertSee('Cilindraje')
            ->assertSee('Periodo')
            ->assertSee('Desactivar')
            ->assertSee('Archivar')
            ->assertSeeInOrder(['ADM001', 'ZZZ999']);

        $this->actingAs($admin)
            ->get(route('company.users.create'))
            ->assertOk()
            ->assertSee('Registro de vehículos');
    }

    public function test_fleet_view_cannot_mutate_and_supervision_alone_cannot_open_registry(): void
    {
        $this->seedWithPilot();
        $admin = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();
        $viewer = $this->collaboratorWithFleet($admin, 'view');
        $mapOnly = $this->collaboratorWithFleet($admin, null);

        SupervisorFleetVehicle::query()->create([
            'security_company_id' => $admin->security_company_id,
            'plate' => 'VER001',
            'brand' => 'Yamaha',
        ]);

        $this->actingAs($viewer)
            ->get(route('company.supervision.vehicles.index'))
            ->assertOk()
            ->assertSee('VER001')
            ->assertDontSee('Alta de vehículo');

        $this->actingAs($viewer)
            ->post(route('company.supervision.vehicles.store'), [
                'plate' => 'NEW001',
                'brand' => 'Honda',
                'owner_type' => 'company',
            ])
            ->assertForbidden();

        $this->actingAs($mapOnly)
            ->get(route('company.supervision.vehicles.index'))
            ->assertForbidden();
    }

    private function collaboratorWithFleet(User $admin, ?string $fleetLevel): User
    {
        $companyId = (int) $admin->security_company_id;
        $document = '1098'.random_int(100000, 999999);
        $title = CompanyJobTitle::query()->firstOrCreate(
            ['security_company_id' => $companyId, 'name' => 'Analista'],
            ['is_active' => true, 'sort_order' => 20],
        );
        $type = CompanyCollaboratorType::query()->firstOrCreate(
            ['security_company_id' => $companyId, 'name' => 'OPERATIVO'],
            ['is_active' => true, 'sort_order' => 10],
        );
        $employee = Employee::query()->create([
            'security_company_id' => $companyId,
            'job_title_id' => $title->id,
            'collaborator_type_id' => $type->id,
            'document_type' => 'CC',
            'document_number' => $document,
            'last_name_paternal' => 'Flota',
            'last_name_maternal' => '',
            'first_names' => $fleetLevel ?? 'Mapa',
            'sex' => 'mujer',
            'birth_date' => '1990-01-01',
            'email' => $document.'@sj-seguridad.test',
            'nationality' => 'COLOMBIANA',
            'blood_group' => BloodGroup::OPositive,
            'is_active' => true,
        ]);
        $grants = ['supervision' => 'view'];
        if ($fleetLevel !== null) {
            $grants['fleet'] = $fleetLevel;
        }
        $user = app(GrantEmployeeAccessService::class)->execute(
            $employee,
            $admin,
            'colaborador',
            'Clave1234!',
            [],
            'ana.flota.'.substr($document, -4),
            $title->name,
            app(ParseAccessGrants::class)->fromInput(
                ['company' => $grants],
                $companyId,
            ),
        );
        $user->update(['must_change_password' => false]);

        return $user;
    }

    public function test_first_shift_vehicle_stores_displacement(): void
    {
        $this->seedWithPilot();
        $token = $this->loginCompanySupervisor();
        $payload = $this->supervisorShiftOpenPayload([
            'vehicle' => [
                'plate' => 'CC150A',
                'brand' => 'Yamaha',
                'line' => 'FZ',
                'model' => '2024',
                'displacement_cc' => 150,
                'owner_type' => 'user',
            ],
        ]);
        unset($payload['vehicle_id']);

        $this->withToken($token)
            ->post('/api/supervision/shifts/open', $payload)
            ->assertCreated();

        $this->assertSame(150, (int) SupervisorFleetVehicle::query()->where('plate', 'CC150A')->value('displacement_cc'));
    }

    public function test_vehicle_expiry_dates_require_pdf_evidence(): void
    {
        Storage::fake('local');
        $this->seedWithPilot();
        $admin = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();
        $soat = now()->addMonths(6)->toDateString();
        $review = now()->addYear()->toDateString();
        $payload = [
            'plate' => 'EVD001',
            'brand' => 'Yamaha',
            'owner_type' => 'company',
            'soat_expires_at' => $soat,
        ];

        $this->actingAs($admin)
            ->post(route('company.supervision.vehicles.store'), $payload)
            ->assertSessionHasErrors(['soat_pdf' => 'Adjunte el PDF de SOAT para guardar la fecha de vencimiento.']);
        $this->assertDatabaseMissing('supervisor_fleet_vehicles', ['plate' => 'EVD001']);

        $this->actingAs($admin)
            ->post(route('company.supervision.vehicles.store'), $payload + [
                'soat_pdf' => UploadedFile::fake()->create('soat.pdf', 80, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors();
        $vehicle = SupervisorFleetVehicle::query()->where('plate', 'EVD001')->firstOrFail();

        $this->actingAs($admin)
            ->put(route('company.supervision.vehicles.update', $vehicle), [
                'soat_expires_at' => $soat,
                'technical_review_expires_at' => $review,
            ])
            ->assertSessionHasErrors(['technical_review_pdf' => 'Adjunte el PDF de Tecnomecánica para guardar la fecha de vencimiento.'])
            ->assertSessionDoesntHaveErrors(['soat_pdf']);
        $this->assertNull($vehicle->fresh()->technical_review_expires_at);

        $this->actingAs($admin)
            ->put(route('company.supervision.vehicles.update', $vehicle), [
                'soat_expires_at' => $soat,
                'technical_review_expires_at' => $review,
                'technical_review_pdf' => UploadedFile::fake()->create('tm.pdf', 80, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame($review, $vehicle->fresh()->technical_review_expires_at?->toDateString());
        $this->assertSame(2, $vehicle->documents()->whereNotNull('pdf_path')->count());
    }

    public function test_owner_picker_lists_only_field_supervisors(): void
    {
        $this->seedWithPilot();
        $admin = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();
        $supervisor = $this->companySupervisor();

        $html = $this->actingAs($admin)
            ->get(route('company.supervision.vehicles.index'))
            ->assertOk()
            ->assertSee('Nombre o cédula', false)
            ->getContent();

        $this->assertStringContainsString($supervisor->username, $html);
        $this->assertStringNotContainsString('integracion.local', $html);
        $this->assertStringNotContainsString('santa librada', $html);

        $this->actingAs($admin)
            ->from(route('company.supervision.vehicles.index'))
            ->post(route('company.supervision.vehicles.store'), [
                'plate' => 'OWNADM',
                'brand' => 'Yamaha',
                'owner_type' => 'user',
                'owner_id' => $admin->id,
            ])
            ->assertSessionHasErrors('owner_id');

        $this->actingAs($admin)
            ->post(route('company.supervision.vehicles.store'), [
                'plate' => 'OWNSUP',
                'brand' => 'Honda',
                'owner_type' => 'user',
                'owner_id' => $supervisor->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame($supervisor->id, (int) SupervisorFleetVehicle::query()->where('plate', 'OWNSUP')->value('owner_id'));
    }

    public function test_archived_view_lists_only_archived_vehicles(): void
    {
        $this->seedWithPilot();
        $admin = User::query()->where('email', 'empresa@sj-seguridad.test')->firstOrFail();
        $active = SupervisorFleetVehicle::query()->create([
            'security_company_id' => $admin->security_company_id,
            'plate' => 'ACT001',
            'brand' => 'Yamaha',
        ]);
        SupervisorFleetVehicle::query()->create([
            'security_company_id' => $admin->security_company_id,
            'plate' => 'ARC001',
            'brand' => 'Honda',
            'is_active' => false,
            'archived_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('company.supervision.vehicles.index'))
            ->assertOk()
            ->assertSee('ACT001')
            ->assertDontSee('ARC001')
            ->assertSee('Archivados');

        $this->actingAs($admin)
            ->get(route('company.supervision.vehicles.index', ['view' => 'archived']))
            ->assertOk()
            ->assertSee('ARC001')
            ->assertDontSee('ACT001')
            ->assertSee('Buscar placa, dueño, fecha, estado')
            ->assertSee('Filtros')
            ->assertDontSee('Alta de vehículo');

        $this->actingAs($admin)
            ->from(route('company.supervision.vehicles.index'))
            ->post(route('company.supervision.vehicles.archive', $active))
            ->assertRedirect(route('company.supervision.vehicles.index', ['view' => 'archived']));
    }
}
