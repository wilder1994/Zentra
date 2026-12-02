<?php

declare(strict_types=1);

namespace App\Services\Observatory;

use App\Enums\ObservatoryEventStatus;
use App\Models\Installation;
use App\Models\ObservatoryCrimeFigure;
use App\Models\ObservatoryCrimeType;
use App\Models\ObservatoryReport;
use App\Models\ObservatoryReportType;
use App\Models\RiskModelParameter;
use App\Support\Geo\CaliComunaLayer;
use App\Support\Geo\CaliVeredaCatalog;
use App\Support\Observatory\RiskCache;
use App\Support\Observatory\RiskMath;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Riesgo actual por instalación: comuna de Cali + reportes con decaimiento. */
final class BuildInstallationRiskService
{
    public function __construct(private readonly CaliComunaLayer $comunas) {}

    /**
     * @param  list<int>|null  $siteIds
     * @return array{
     *     parameters: RiskModelParameter,
     *     year: int,
     *     rows: list<array<string, mixed>>,
     *     crime_types: \Illuminate\Support\Collection<int, ObservatoryCrimeType>,
     *     report_types: \Illuminate\Support\Collection<int, ObservatoryReportType>
     * }
     */
    public function execute(int $companyId, ?int $clientId, ?array $siteIds, string $trigger = 'recalculo'): array
    {
        $key = 'obs-risk:'.RiskCache::version($companyId).':'.md5((string) json_encode([$companyId, $clientId, $siteIds]));

        $board = Cache::remember($key, 20, function () use ($companyId, $clientId, $siteIds): array {
        $parameters = RiskModelParameter::forCompany($companyId);
        $year = (int) now()->year;
        $commune = $this->communeScores($companyId, $year);

        $sites = Installation::query()
            ->withoutGlobalScopes()
            ->where('is_active', true)
            ->whereHas('client', function ($query) use ($companyId, $clientId): void {
                $query->where('security_company_id', $companyId)->where('has_observatory', true);
                if ($clientId !== null) {
                    $query->whereKey($clientId);
                }
            })
            ->when($siteIds !== null, fn ($query) => $query->whereIn('id', $siteIds === [] ? [0] : $siteIds))
            ->with(['client:id,name', 'profile:id,name'])
            ->orderBy('name')
            ->get();

        $reports = ObservatoryReport::query()
            ->whereIn('installation_id', $sites->pluck('id'))
            ->whereNotNull('observatory_report_type_id')
            ->with(['reportType:id,impacto,urgencia', 'event:id,status'])
            ->get(['id', 'installation_id', 'observatory_report_type_id', 'event_id', 'created_at']);

        $bySite = $reports->groupBy(fn (ObservatoryReport $report): int => (int) $report->installation_id);
        $lambda = $parameters->lambda();
        $rows = [];

        foreach ($sites as $site) {
            $hit = $this->comunas->locate(
                $site->latitude !== null ? (float) $site->latitude : null,
                $site->longitude !== null ? (float) $site->longitude : null,
            );
            $code = $hit['code'] ?? '';
            $vereda = null;
            if ($code === '') {
                $vereda = CaliVeredaCatalog::match($site->commune);
                $code = $vereda['code'] ?? '';
            }
            $rCommune = $code !== '' ? (float) ($commune[$code] ?? 0) : 0.0;
            $comuna = $code !== ''
                ? (string) ($hit['name'] ?? ($vereda['label'] ?? 'Sin comuna / sin geolocalización'))
                : 'Sin comuna / sin geolocalización';
            $bucket = $bySite->get((int) $site->id, collect());
            $sum = 0.0;
            $max = 0.0;
            foreach ($bucket as $report) {
                $type = $report->reportType;
                if (! $type instanceof ObservatoryReportType) {
                    continue;
                }
                $weight = RiskMath::weight((int) $type->impacto, (int) $type->urgencia);
                $days = $this->elapsedDays($report->created_at);
                $sum += RiskMath::aporte($weight, RiskMath::decay($lambda, $days), $parameters->closedReportFactor(), $this->folioClosed($report));
                $max = max($max, $weight);
            }
            $rSite = RiskMath::installationScore($sum, $parameters->report_points_for_full);
            $final = RiskMath::integrated($parameters, $rCommune, $rSite);
            $rows[] = [
                'id' => (int) $site->id,
                'name' => $site->name,
                'client' => $site->client?->name ?? '',
                'comuna' => $comuna,
                'reports' => $bucket->count(),
                'max_severity' => round($max, 1),
                'weighted_sum' => round($sum, 2),
                'r_commune' => $rCommune,
                'r_installation' => $rSite,
                'r_final' => $final,
                'band' => $parameters->bandOf($final),
                'profile' => $site->profile?->name ?? '',
                'schedule' => $site->scheduleLabel(),
                'context' => (string) ($site->risk_context_notes ?? ''),
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['r_final'] <=> $a['r_final'] ?: strcmp($a['name'], $b['name']));

        return [
            'parameters' => $parameters,
            'year' => $year,
            'rows' => $rows,
            'crime_types' => ObservatoryCrimeType::query()
                ->where('security_company_id', $companyId)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'report_types' => ObservatoryReportType::query()
                ->where('security_company_id', $companyId)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
        ];
        });

        $sync = app(SyncInstallationRiskAlerts::class);
        $sync->sync($companyId, $board['rows'], $trigger);

        return [
            ...$board,
            'alerts' => $sync->pending(
                $companyId,
                array_map(static fn (array $row): int => (int) $row['id'], $board['rows']),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function reportLog(int $companyId, array $filters = []): LengthAwarePaginator
    {
        $parameters = RiskModelParameter::forCompany($companyId);
        $lambda = $parameters->lambda();
        $query = ObservatoryReport::query()
            ->whereHas('client', fn ($inner) => $inner->where('security_company_id', $companyId))
            ->with(['reportType:id,name,slug,impacto,urgencia', 'installation:id,name,commune', 'event:id,status']);

        $this->filterReportLog($query, $filters);

        $reports = $query
            ->orderByDesc('observatory_reports.id')
            ->paginate(20)
            ->withQueryString();

        $reports->setCollection($reports->getCollection()->map(function (ObservatoryReport $report) use ($parameters, $lambda): array {
            $type = $report->reportType;
            $impacto = $type instanceof ObservatoryReportType ? (int) $type->impacto : 0;
            $urgencia = $type instanceof ObservatoryReportType ? (int) $type->urgencia : 0;
            $score = $impacto > 0 && $urgencia > 0 ? (int) RiskMath::score($impacto, $urgencia) : 0;
            $weight = $impacto > 0 && $urgencia > 0 ? RiskMath::weight($impacto, $urgencia) : 0.0;
            $days = $this->elapsedDays($report->created_at);
            $decay = RiskMath::decay($lambda, $days);
            $closed = $this->folioClosed($report);
            $closedFactor = $parameters->closedReportFactor();
            $aporte = RiskMath::aporte($weight, $decay, $closedFactor, $closed);

            return [
                'id' => (int) $report->id,
                'site' => $report->installation?->name ?? '—',
                'type' => $type instanceof ObservatoryReportType ? $type->name : $report->kindLabel(),
                'cruce' => $impacto > 0 ? $impacto.'×'.$urgencia : '—',
                'score' => $score,
                'cell_band' => $score > 0 ? RiskMath::cellBand($score) : 'BAJO',
                'days' => $days,
                'severity' => $weight,
                'decay' => round($decay, 3),
                'aporte' => $aporte,
                'aporte_band' => RiskMath::contributionBand($aporte),
                'folio_closed' => $closed,
                'closed_factor' => $closed ? $closedFactor : 1.0,
            ];
        }));

        return $reports;
    }

    /**
     * Comunas de Cali en el orden del catálogo, con el índice exógeno del año en curso.
     *
     * @return list<array{name: string, score: float, band: string, color: string}>
     */
    public function comunaBoard(int $companyId, string $onlyCode = ''): array
    {
        $parameters = RiskModelParameter::forCompany($companyId);
        $scores = $this->communeScores($companyId, (int) now()->year);
        $rows = [];
        foreach ($this->comunas->catalog() as $comuna) {
            if ($onlyCode !== '' && $comuna['code'] !== $onlyCode) {
                continue;
            }
            $score = (float) ($scores[$comuna['code']] ?? 0);
            $band = RiskMath::band($score, $parameters);
            $rows[] = [
                'name' => $comuna['name'],
                'score' => $score,
                'band' => $band,
                'color' => $parameters->colorFor($band),
            ];
        }

        return $rows;
    }

    /** @return array<string, float> */
    private function communeScores(int $companyId, int $year): array
    {
        $types = ObservatoryCrimeType::query()
            ->where('security_company_id', $companyId)
            ->where('is_active', true)
            ->get();
        $weights = [];
        foreach ($types as $type) {
            $weights[(int) $type->id] = RiskMath::weight((int) $type->impacto, (int) $type->probabilidad);
        }

        $figures = ObservatoryCrimeFigure::query()
            ->where('security_company_id', $companyId)
            ->where('year', $year)
            ->get();

        $index = [];
        foreach ($this->comunas->catalog() as $comuna) {
            $code = (string) $comuna['code'];
            $index[$code] = $this->weighted($figures, $code, $weights);
        }
        foreach (CaliVeredaCatalog::all() as $vereda) {
            $index[$vereda['code']] = $this->weighted($figures, $vereda['code'], $weights);
        }

        $comunaMax = 0.0;
        foreach ($this->comunas->codes() as $code) {
            $comunaMax = max($comunaMax, $index[$code] ?? 0);
        }
        $veredaMax = 0.0;
        foreach (CaliVeredaCatalog::codes() as $code) {
            $veredaMax = max($veredaMax, $index[$code] ?? 0);
        }
        $scores = [];
        foreach ($index as $code => $value) {
            $max = str_starts_with((string) $code, 'v') ? $veredaMax : $comunaMax;
            $scores[$code] = $max > 0 ? round(($value / $max) * 100, 1) : 0.0;
        }

        return $scores;
    }

    /**
     * @param  Collection<int, ObservatoryCrimeFigure>  $figures
     * @param  array<int, float>  $weights
     */
    private function weighted(Collection $figures, string $code, array $weights): float
    {
        $total = 0.0;
        foreach ($figures->where('comuna_code', $code) as $figure) {
            $total += (int) $figure->total * ($weights[(int) $figure->observatory_crime_type_id] ?? 0);
        }

        return $total;
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<ObservatoryReport>  $query
     * @param  array<string, mixed>  $filters
     */
    private function filterReportLog($query, array $filters): void
    {
        $installationId = (int) ($filters['installation_id'] ?? 0);
        if ($installationId > 0) {
            $query->where('installation_id', $installationId);
        }

        $typeId = (int) ($filters['observatory_report_type_id'] ?? 0);
        if ($typeId > 0) {
            $query->where('observatory_report_type_id', $typeId);
        }

        $folio = (string) ($filters['folio'] ?? '');
        if ($folio === 'cerrado') {
            $query->whereHas('event', fn ($event) => $event->where('status', ObservatoryEventStatus::Cerrado->value));
        } elseif ($folio === 'abierto') {
            $query->whereDoesntHave('event', fn ($event) => $event->where('status', ObservatoryEventStatus::Cerrado->value));
        }

        $from = $this->dayBoundary((string) ($filters['from'] ?? ''), false);
        if ($from instanceof Carbon) {
            $query->where('created_at', '>=', $from);
        }
        $to = $this->dayBoundary((string) ($filters['to'] ?? ''), true);
        if ($to instanceof Carbon) {
            $query->where('created_at', '<=', $to);
        }

        $this->whereCellBand($query, (string) ($filters['cell_band'] ?? ''));

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term === '') {
            return;
        }

        $query->where(function ($inner) use ($term): void {
            if (ctype_digit($term)) {
                $inner->orWhere('observatory_reports.id', (int) $term);
            }
            $like = '%'.$term.'%';
            $inner->orWhereHas('installation', function ($installation) use ($like): void {
                $installation->where('name', 'like', $like)->orWhere('commune', 'like', $like);
            });
            $inner->orWhereHas('reportType', fn ($type) => $type->where('name', 'like', $like));
        });
    }

    /**
     * Mismos cortes que RiskMath::cellBand: bajo &lt; 6, medio 6–11, alto 12–19, crítico desde 20.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<ObservatoryReport>  $query
     */
    private function whereCellBand($query, string $band): void
    {
        $band = strtoupper($band);
        if (! in_array($band, ['BAJO', 'MEDIO', 'ALTO', 'CRITICO'], true)) {
            return;
        }

        $product = '(impacto * urgencia)';
        if ($band === 'BAJO') {
            $query->where(function ($wrap) use ($product): void {
                $wrap->whereDoesntHave('reportType')
                    ->orWhereHas('reportType', fn ($type) => $type->whereRaw($product.' < 6'));
            });

            return;
        }

        $query->whereHas('reportType', function ($type) use ($band, $product): void {
            if ($band === 'MEDIO') {
                $type->whereRaw($product.' >= 6')->whereRaw($product.' < 12');
            } elseif ($band === 'ALTO') {
                $type->whereRaw($product.' >= 12')->whereRaw($product.' < 20');
            } else {
                $type->whereRaw($product.' >= 20');
            }
        });
    }

    private function dayBoundary(string $value, bool $end): ?Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $day = Carbon::createFromFormat('Y-m-d', $value);
        if (! $day instanceof Carbon) {
            return null;
        }

        return $end ? $day->endOfDay() : $day->startOfDay();
    }

    private function folioClosed(ObservatoryReport $report): bool
    {
        return $report->event?->status === ObservatoryEventStatus::Cerrado;
    }

    private function elapsedDays(?Carbon $at): int
    {
        if ($at === null || $at->greaterThan(now())) {
            return 0;
        }

        return max(0, (int) $at->copy()->startOfDay()->diffInDays(now()->startOfDay()));
    }
}
