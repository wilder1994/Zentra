<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SupervisorFleetOwnerType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class SupervisorFleetVehicle extends Model
{
    protected $fillable = [
        'security_company_id',
        'registered_by_user_id',
        'owner_type',
        'owner_id',
        'plate',
        'brand',
        'line',
        'model',
        'color',
        'type',
        'displacement_cc',
        'is_active',
        'archived_at',
        'soat_expires_at',
        'technical_review_expires_at',
        'last_km',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $vehicle): void {
            if ($vehicle->owner_type === null) {
                $vehicle->owner_type = SupervisorFleetOwnerType::Company;
            }
            if ($vehicle->owner_id === null && $vehicle->owner_type === SupervisorFleetOwnerType::Company) {
                $vehicle->owner_id = $vehicle->security_company_id;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'owner_type' => SupervisorFleetOwnerType::class,
            'owner_id' => 'integer',
            'displacement_cc' => 'integer',
            'is_active' => 'boolean',
            'archived_at' => 'datetime',
            'soat_expires_at' => 'date',
            'technical_review_expires_at' => 'date',
            'last_km' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(SecurityCompany::class, 'security_company_id');
    }

    public function ownerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(SupervisorFleetVehicleDocument::class);
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(SupervisorShift::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isOperational(): bool
    {
        return ! $this->isArchived() && ($this->is_active ?? true);
    }

    public function typeKey(): string
    {
        $type = mb_strtolower(trim((string) $this->type));

        return match (true) {
            in_array($type, ['moto', 'motocicleta', 'motorcycle'], true) => 'moto',
            in_array($type, ['carro', 'car', 'auto', 'automovil', 'automóvil'], true) => 'carro',
            default => '',
        };
    }

    public function ownerLabel(): string
    {
        if ($this->owner_type === SupervisorFleetOwnerType::User) {
            return $this->ownerUser?->name ?: 'Usuario';
        }

        return 'Empresa';
    }

    public function displayName(): string
    {
        $parts = array_filter([$this->plate, $this->brand, $this->line, $this->model]);

        return implode(' · ', $parts);
    }

    public static function normalizePlate(string $plate): string
    {
        return strtoupper(preg_replace('/\s+/', '', $plate) ?? $plate);
    }
}
