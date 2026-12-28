<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SupervisorShiftCloseDraft extends Model
{
    protected $fillable = [
        'supervisor_shift_id',
        'user_id',
        'km_end',
        'odometer_path',
        'selfie_path',
    ];

    protected function casts(): array
    {
        return [
            'km_end' => 'integer',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(SupervisorShift::class, 'supervisor_shift_id');
    }
}
