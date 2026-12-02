<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SupervisorPostModality extends Model
{
    protected $fillable = [
        'security_company_id',
        'hours',
        'name',
        'name_key',
        'is_active',
        'sort_order',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $modality): void {
            $modality->name = self::normalizeName($modality->name);
            $modality->name_key = self::nameKey($modality->name);
        });
    }

    public static function normalizeName(mixed $name): ?string
    {
        $text = preg_replace('/\s+/u', ' ', trim((string) $name)) ?? '';

        return $text === '' ? null : $text;
    }

    public static function nameKey(?string $name): string
    {
        return $name === null || $name === '' ? '' : mb_strtolower($name);
    }

    protected function casts(): array
    {
        return [
            'hours' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function securityCompany(): BelongsTo
    {
        return $this->belongsTo(SecurityCompany::class);
    }

    public function label(): string
    {
        $base = $this->hours.' h';
        $name = trim((string) $this->name);

        return $name !== '' ? $base.' · '.$name : $base;
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('hours');
    }

    /**
     * @return array<int, string> id => etiqueta
     */
    public static function optionsForCompany(int $companyId, ?int $includeId = null): array
    {
        $rows = self::query()
            ->where('security_company_id', $companyId)
            ->where(function ($q) use ($includeId) {
                $q->where('is_active', true);
                if ($includeId !== null && $includeId > 0) {
                    $q->orWhere('id', $includeId);
                }
            })
            ->orderBy('sort_order')
            ->orderBy('hours')
            ->orderBy('name_key')
            ->get();

        $options = [];
        foreach ($rows as $row) {
            $options[$row->id] = $row->label();
        }

        return $options;
    }

    public static function defaultOptionId(int $companyId): int
    {
        $id = self::query()
            ->where('security_company_id', $companyId)
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN hours = 12 THEN 0 ELSE 1 END')
            ->orderBy('sort_order')
            ->orderBy('hours')
            ->value('id');

        return (int) ($id ?? 0);
    }
}
