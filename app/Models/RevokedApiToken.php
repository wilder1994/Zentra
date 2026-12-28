<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RevokedApiToken extends Model
{
    public const REASON_COMPANY_SUSPENDED = 'company_suspended';

    protected $fillable = [
        'token_id',
        'token_hash',
        'user_id',
        'security_company_id',
        'reason',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'revoked_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(SecurityCompany::class, 'security_company_id');
    }
}
