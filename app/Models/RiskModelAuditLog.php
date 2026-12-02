<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RiskModelAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'security_company_id',
        'user_id',
        'scope',
        'target_key',
        'old_values',
        'new_values',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(SecurityCompany::class, 'security_company_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeLabel(): string
    {
        return match ($this->scope) {
            'parameters' => 'Parámetros del motor',
            'crime_catalog' => 'Catálogo de delitos',
            'report_catalog' => 'Catálogo de reportes',
            'crime_figures' => 'Cifras delictivas',
            default => (string) $this->scope,
        };
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public function changes(): array
    {
        $old = $this->old_values ?? [];
        $new = $this->new_values ?? [];
        $rows = [];
        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $key) {
            $before = $old[$key] ?? null;
            $after = $new[$key] ?? null;
            if ($before !== $after) {
                $rows[(string) $key] = [$before, $after];
            }
        }

        return $rows;
    }
};
