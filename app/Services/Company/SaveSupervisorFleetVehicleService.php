<?php

declare(strict_types=1);

namespace App\Services\Company;

use App\Enums\SupervisorFleetDocumentKind;
use App\Enums\SupervisorFleetOwnerType;
use App\Models\SupervisorFleetVehicle;
use App\Models\SupervisorFleetVehicleDocument;
use App\Models\User;
use App\Support\Supervision\SupervisorFleetDocumentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class SaveSupervisorFleetVehicleService
{
    public function __construct(
        private readonly SupervisorFleetVehicleAccess $access,
    ) {}

    /**
     * @param  array{
     *     plate: string,
     *     brand: string,
     *     line?: string|null,
     *     model?: string|null,
     *     color?: string|null,
     *     type?: string|null,
     *     displacement_cc?: int|null,
     *     owner_type: string,
     *     owner_id?: int|null,
     *     soat_expires_at?: string|null,
     *     technical_review_expires_at?: string|null
     * }  $data
     * @param  array<string, UploadedFile>|null  $evidence  Null omits the PDF requirement.
     */
    public function create(User $actor, int $companyId, array $data, ?array $evidence = null): SupervisorFleetVehicle
    {
        if ($evidence !== null) {
            $this->assertEvidence(null, $data, $evidence);
        }

        $ownerType = SupervisorFleetOwnerType::from($data['owner_type']);
        $ownerId = $this->resolveOwnerId($actor, $companyId, $ownerType, $data['owner_id'] ?? null);
        $plate = SupervisorFleetVehicle::normalizePlate($data['plate']);

        $exists = SupervisorFleetVehicle::query()
            ->where('security_company_id', $companyId)
            ->where('plate', $plate)
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages([
                'plate' => 'Ya hay un vehículo con esa placa.',
            ]);
        }

        return DB::transaction(function () use ($actor, $companyId, $data, $evidence, $ownerType, $ownerId, $plate): SupervisorFleetVehicle {
            $payload = [
                'security_company_id' => $companyId,
                'registered_by_user_id' => $actor->id,
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
                'plate' => $plate,
                'brand' => $data['brand'],
                'line' => $data['line'] ?? null,
                'model' => $data['model'] ?? null,
                'color' => $data['color'] ?? null,
                'type' => $data['type'] ?? null,
                'soat_expires_at' => $data['soat_expires_at'] ?? null,
                'technical_review_expires_at' => $data['technical_review_expires_at'] ?? null,
                'last_km' => 0,
            ];
            if (Schema::hasColumn('supervisor_fleet_vehicles', 'displacement_cc')) {
                $payload['displacement_cc'] = $data['displacement_cc'] ?? null;
            }
            if (Schema::hasColumn('supervisor_fleet_vehicles', 'is_active')) {
                $payload['is_active'] = true;
            }

            $vehicle = SupervisorFleetVehicle::query()->create($payload);
            $this->storeEvidence($vehicle, $actor, $evidence ?? []);

            return $vehicle;
        });
    }

    /**
     * @param  array{
     *     plate?: string,
     *     brand?: string,
     *     line?: string|null,
     *     model?: string|null,
     *     color?: string|null,
     *     type?: string|null,
     *     displacement_cc?: int|null,
     *     owner_type?: string,
     *     owner_id?: int|null,
     *     soat_expires_at?: string|null,
     *     technical_review_expires_at?: string|null
     * }  $data
     * @param  array<string, UploadedFile>|null  $evidence  Null omits the PDF requirement.
     */
    public function update(SupervisorFleetVehicle $vehicle, array $data, ?User $actor = null, ?array $evidence = null): SupervisorFleetVehicle
    {
        if ($evidence !== null) {
            $this->assertEvidence($vehicle, $data, $evidence);
        }

        if ($actor !== null && isset($data['owner_type']) && $this->access->canAssignOwner($actor)) {
            $ownerType = SupervisorFleetOwnerType::from($data['owner_type']);
            $vehicle->owner_type = $ownerType;
            $vehicle->owner_id = $this->resolveOwnerId(
                $actor,
                (int) $vehicle->security_company_id,
                $ownerType,
                $data['owner_id'] ?? null,
                $vehicle->owner_type === SupervisorFleetOwnerType::User ? (int) $vehicle->owner_id : null,
            );
        }

        if (isset($data['plate'])) {
            $plate = SupervisorFleetVehicle::normalizePlate($data['plate']);
            $taken = SupervisorFleetVehicle::query()
                ->where('security_company_id', $vehicle->security_company_id)
                ->where('plate', $plate)
                ->whereKeyNot($vehicle->id)
                ->exists();
            if ($taken) {
                throw ValidationException::withMessages([
                    'plate' => 'Ya hay un vehículo con esa placa.',
                ]);
            }
            $vehicle->plate = $plate;
        }

        $fields = ['brand', 'line', 'model', 'color', 'type', 'soat_expires_at', 'technical_review_expires_at'];
        if (Schema::hasColumn('supervisor_fleet_vehicles', 'displacement_cc')) {
            $fields[] = 'displacement_cc';
        }
        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $vehicle->{$field} = $data[$field];
            }
        }

        DB::transaction(function () use ($vehicle, $actor, $evidence): void {
            $vehicle->save();
            $this->syncDocumentDates($vehicle);
            if ($actor !== null) {
                $this->storeEvidence($vehicle, $actor, $evidence ?? []);
            }
        });

        return $vehicle->fresh(['documents', 'ownerUser']);
    }

    public function storePdf(
        SupervisorFleetVehicle $vehicle,
        User $actor,
        SupervisorFleetDocumentKind $kind,
        UploadedFile $file,
        ?string $expiresAt = null,
    ): SupervisorFleetVehicleDocument {
        $dir = 'supervision/'.$vehicle->security_company_id.'/fleet/'.$vehicle->id;
        $path = $file->storeAs($dir, $kind->value.'.pdf', 'local');

        if ($expiresAt !== null && $expiresAt !== '') {
            $vehicle->{$kind->dateColumn()} = $expiresAt;
            $vehicle->save();
        }

        $document = SupervisorFleetVehicleDocument::query()->updateOrCreate(
            [
                'supervisor_fleet_vehicle_id' => $vehicle->id,
                'kind' => $kind,
            ],
            [
                'expires_at' => $vehicle->{$kind->dateColumn()},
                'pdf_path' => $path,
                'uploaded_by_user_id' => $actor->id,
            ],
        );

        return $document;
    }

    public function setActive(SupervisorFleetVehicle $vehicle, bool $active): SupervisorFleetVehicle
    {
        $this->assertRegistryColumns();

        if ($vehicle->isArchived()) {
            throw ValidationException::withMessages([
                'vehicle' => 'Desarchive el vehículo antes de cambiar su estado.',
            ]);
        }

        $vehicle->is_active = $active;
        $vehicle->save();

        return $vehicle;
    }

    public function archive(SupervisorFleetVehicle $vehicle): SupervisorFleetVehicle
    {
        $this->assertRegistryColumns();

        $vehicle->archived_at = now();
        $vehicle->is_active = false;
        $vehicle->save();

        return $vehicle;
    }

    public function restore(SupervisorFleetVehicle $vehicle): SupervisorFleetVehicle
    {
        $this->assertRegistryColumns();

        $vehicle->archived_at = null;
        $vehicle->is_active = true;
        $vehicle->save();

        return $vehicle;
    }

    public function deleteIfUnused(SupervisorFleetVehicle $vehicle): void
    {
        if ($vehicle->shifts()->exists()) {
            throw ValidationException::withMessages([
                'vehicle' => 'Este vehículo tiene turnos. Archívelo en lugar de eliminarlo.',
            ]);
        }

        $vehicle->documents()->delete();
        $vehicle->delete();
    }

    public function assertUsableForShift(User $user, SupervisorFleetVehicle $vehicle): void
    {
        if (! $this->access->supervisorCanUse($user, $vehicle)) {
            throw ValidationException::withMessages([
                'vehicle_id' => 'Ese vehículo no está disponible para usted.',
            ]);
        }

        $status = SupervisorFleetDocumentStatus::forVehicle($vehicle);
        if ($status['blocked']) {
            throw ValidationException::withMessages([
                'vehicle_id' => $status['message'],
            ]);
        }
    }

    private function resolveOwnerId(User $actor, int $companyId, SupervisorFleetOwnerType $ownerType, mixed $ownerId, ?int $currentOwnerId = null): int
    {
        if ($ownerType === SupervisorFleetOwnerType::Company) {
            return $companyId;
        }

        $id = $ownerId !== null ? (int) $ownerId : (int) $actor->id;
        $owner = User::query()
            ->whereKey($id)
            ->where('security_company_id', $companyId)
            ->first();
        if ($owner === null) {
            throw ValidationException::withMessages([
                'owner_id' => 'El usuario dueño no pertenece a esta empresa.',
            ]);
        }

        if (! $owner->hasRole('supervisor') && (int) $owner->id !== (int) $currentOwnerId) {
            throw ValidationException::withMessages([
                'owner_id' => 'El dueño debe ser un usuario de campo.',
            ]);
        }

        if (! $this->access->canAssignOwner($actor) && (int) $owner->id !== (int) $actor->id) {
            throw ValidationException::withMessages([
                'owner_id' => 'Solo puede registrar un vehículo a su nombre.',
            ]);
        }

        return (int) $owner->id;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile>  $evidence
     */
    private function assertEvidence(?SupervisorFleetVehicle $vehicle, array $data, array $evidence): void
    {
        $errors = [];
        foreach (SupervisorFleetDocumentKind::cases() as $kind) {
            $column = $kind->dateColumn();
            if (! array_key_exists($column, $data)) {
                continue;
            }

            $next = filled($data[$column]) ? CarbonImmutable::parse($data[$column])->toDateString() : null;
            $current = $vehicle?->{$column}?->toDateString();
            if ($next === $current || isset($evidence[$kind->value])) {
                continue;
            }

            $errors[$kind->value.'_pdf'] = 'Adjunte el PDF de '.$kind->label().' para guardar la fecha de vencimiento.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @param  array<string, UploadedFile>  $evidence */
    private function storeEvidence(SupervisorFleetVehicle $vehicle, User $actor, array $evidence): void
    {
        foreach (SupervisorFleetDocumentKind::cases() as $kind) {
            if (isset($evidence[$kind->value])) {
                $this->storePdf($vehicle, $actor, $kind, $evidence[$kind->value]);
            }
        }
    }

    private function syncDocumentDates(SupervisorFleetVehicle $vehicle): void
    {
        foreach (SupervisorFleetDocumentKind::cases() as $kind) {
            SupervisorFleetVehicleDocument::query()
                ->where('supervisor_fleet_vehicle_id', $vehicle->id)
                ->where('kind', $kind)
                ->update(['expires_at' => $vehicle->{$kind->dateColumn()}]);
        }
    }

    private function assertRegistryColumns(): void
    {
        if (
            Schema::hasColumn('supervisor_fleet_vehicles', 'is_active')
            && Schema::hasColumn('supervisor_fleet_vehicles', 'archived_at')
        ) {
            return;
        }

        throw ValidationException::withMessages([
            'vehicle' => 'El estado del vehículo aún no está disponible en este entorno.',
        ]);
    }
}
