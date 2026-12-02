<?php

declare(strict_types=1);

namespace App\Services\Observatory;

use App\Models\Client;
use App\Models\ObservatoryReportType;
use App\Support\Observatory\RiskCache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Alta, cambio y baja del catálogo de hechos de la empresa. */
final class ManageObservatoryReportTypesService
{
    public function __construct(
        private readonly EnsureObservatoryReportTypesService $ensure,
        private readonly RecordRiskModelAudit $audit,
    ) {}

    /** @param  array{name: string, color: string, impacto: int|string, urgencia: int|string}  $data */
    public function create(Client $client, array $data, bool $active): ObservatoryReportType
    {
        $this->ensure->execute($client);
        $name = trim($data['name']);
        if ($this->nameTaken($client, $name)) {
            throw ValidationException::withMessages(['name' => 'Ya existe un registro con ese nombre.']);
        }

        $type = ObservatoryReportType::query()->create([
            'security_company_id' => $client->security_company_id,
            'name' => $name,
            'slug' => $this->ensure->uniqueSlug($client, $name),
            'impacto' => (int) $data['impacto'],
            'urgencia' => (int) $data['urgencia'],
            'color' => strtolower($data['color']),
            'is_active' => $active,
            'sort_order' => (int) $client->observatoryReportTypes()->max('sort_order') + 1,
        ]);
        $companyId = (int) $client->security_company_id;
        RiskCache::bump($companyId);
        $this->audit->write($companyId, 'report_catalog', 'report_type:'.$type->id, [], $this->reportState($type));

        return $type;
    }

    /** @param  array{name: string, color: string, impacto: int|string, urgencia: int|string}  $data */
    public function update(ObservatoryReportType $type, array $data, bool $active): void
    {
        if (! $active && $this->othersActive($type) === 0) {
            throw ValidationException::withMessages(['is_active' => 'Deja al menos un registro activo.']);
        }
        $name = trim($data['name']);
        $client = Client::query()->where('security_company_id', $type->security_company_id)->firstOrFail();
        if ($this->nameTaken($client, $name, (int) $type->id)) {
            throw ValidationException::withMessages(['name' => 'Ya existe un registro con ese nombre.']);
        }

        $before = $this->reportState($type);
        $type->update([
            'name' => $name,
            'impacto' => (int) $data['impacto'],
            'urgencia' => (int) $data['urgencia'],
            'color' => strtolower($data['color']),
            'is_active' => $active,
        ]);
        $companyId = (int) $type->security_company_id;
        RiskCache::bump($companyId);
        $this->audit->write($companyId, 'report_catalog', 'report_type:'.$type->id, $before, $this->reportState($type));
    }

    public function delete(ObservatoryReportType $type): void
    {
        if ($type->reports()->exists()) {
            throw ValidationException::withMessages(['type' => 'Tiene reportes. Desactívalo en vez de borrarlo.']);
        }
        if ($type->is_active && $this->othersActive($type) === 0) {
            throw ValidationException::withMessages(['type' => 'Deja al menos un registro activo.']);
        }

        $companyId = (int) $type->security_company_id;
        $before = $this->reportState($type);
        $type->delete();
        RiskCache::bump($companyId);
        $this->audit->write($companyId, 'report_catalog', 'report_type:'.$type->id, $before, []);
    }

    /**
     * @return array{name: string, impacto: int, urgencia: int, color: string, is_active: bool}
     */
    private function reportState(ObservatoryReportType $type): array
    {
        return [
            'name' => (string) $type->name,
            'impacto' => (int) $type->impacto,
            'urgencia' => (int) $type->urgencia,
            'color' => (string) $type->color,
            'is_active' => (bool) $type->is_active,
        ];
    }

    private function othersActive(ObservatoryReportType $type): int
    {
        return ObservatoryReportType::query()
            ->where('security_company_id', $type->security_company_id)
            ->where('is_active', true)
            ->whereKeyNot($type->id)
            ->count();
    }

    private function nameTaken(Client $client, string $name, ?int $ignoreId = null): bool
    {
        $folded = self::fold($name);

        return $client->observatoryReportTypes()
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->pluck('name')
            ->contains(fn (string $other): bool => self::fold($other) === $folded);
    }

    private static function fold(string $text): string
    {
        return Str::lower(Str::ascii(trim(preg_replace('/\s+/', ' ', $text) ?? $text)));
    }
}
