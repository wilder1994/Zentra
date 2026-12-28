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
