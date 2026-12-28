<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SupervisorFleetDocumentKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SupervisorFleetVehicleDocument extends Model
{
    protected $fillable = [
        'supervisor_fleet_vehicle_id',
        'kind',
        'expires_at',
        'pdf_path',
        'uploaded_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'kind' => SupervisorFleetDocumentKind::class,
            'expires_at' => 'date',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(SupervisorFleetVehicle::class, 'supervisor_fleet_vehicle_id');
    }
}
