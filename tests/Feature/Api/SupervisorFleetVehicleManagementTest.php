<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\SupervisorFleetOwnerType;
use App\Models\SupervisorFleetVehicle;
use App\Models\SupervisorFleetVehicleDocument;
use App\Models\User;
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
            ->assertSee('Buscar placa, dueño, fecha, estado')
            ->assertSee('Modelo')
            ->assertSee('Cilindraje')
            ->assertSee('Periodo')
            ->assertSeeInOrder(['ADM001', 'ZZZ999']);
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
}
