<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class InstallationRiskAlert extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'security_company_id',
        'installation_id',
        'previous_band',
        'new_band',
        'r_final',
        'trigger_source',
        'acknowledged_by',
        'acknowledged_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'r_final' => 'float',
            'acknowledged_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(SecurityCompany::class, 'security_company_id');
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function sourceLabel(): string
    {
        return match ($this->trigger_source) {
            'reporte' => 'Reporte',
            'parametros' => 'Parámetros',
            default => 'Recálculo',
        };
    }
};
