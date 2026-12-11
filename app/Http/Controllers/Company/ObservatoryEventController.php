<?php

declare(strict_types=1);

namespace App\Http\Controllers\Company;

use App\Enums\ObservatoryEventStatus;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Installation;
use App\Models\ObservatoryEvent;
use App\Models\ObservatoryReport;
use App\Models\ObservatoryReportType;
use App\Models\RiskModelAuditLog;
use App\Models\RiskModelParameter;
use App\Models\SecurityCompany;
use App\Services\Observatory\BuildObservatoryBoardService;
use App\Services\Observatory\ManageObservatoryCrimeFiguresService;
use App\Services\Observatory\BuildObservatoryMapService;
use App\Services\Observatory\BuildInstallationRiskService;
use App\Services\Observatory\EnsureObservatoryReportTypesService;
use App\Services\Observatory\BuildObservatoryExportDataService;
use App\Services\Observatory\ExportObservatoryBoardService;
use App\Services\Observatory\MoveObservatoryReportService;
use App\Services\Observatory\ObservatoryChartPalette;
use App\Services\Observatory\PresentObservatoryLiveService;
use App\Services\Observatory\UpdateObservatoryEventStatusService;
use App\Support\Geo\CaliComunaLayer;
use App\Support\Geo\CaliVeredaCatalog;
use App\Support\Observatory\ObservatoryFilters;
use App\Support\Platform\ActingCompanyResolver;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ObservatoryEventController extends Controller
{
    public function __construct(
        private readonly UpdateObservatoryEventStatusService $statuses,
        private readonly MoveObservatoryReportService $moves,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ObservatoryEvent::class);

        $companyId = $this->companyId($request);
        $allowed = $this->allowedSites($request);
        $filters = ObservatoryFilters::fromRequest($request, $companyId, null, $allowed);
        $board = app(BuildObservatoryBoardService::class);
        $siteIds = $filters->siteIds($companyId, $allowed);
        $clients = $this->clients($companyId);

        return view('modules.observatory.company.index', [
            'filters' => $filters,
            'events' => $this->events($board, $companyId, $siteIds, $filters)->paginate(20)->withQueryString(),
            'board' => $this->board($board, $companyId, $siteIds, $filters),
            'map' => $this->map($companyId, $siteIds, $filters),
            'filterOptions' => $this->filterOptions($companyId, $clients, $filters),
            'shareClients' => $clients,
            'risk' => app(BuildInstallationRiskService::class)->execute($companyId, $filters->clientId, $siteIds),
            'canPaintCharts' => $request->user()?->can('observatory.events.update') ?? false,
        ]);
    }

    public function live(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ObservatoryEvent::class);

        $companyId = $this->companyId($request);
        $allowed = $this->allowedSites($request);
        $filters = ObservatoryFilters::fromRequest($request, $companyId, null, $allowed);
        $board = app(BuildObservatoryBoardService::class);
        $siteIds = $filters->siteIds($companyId, $allowed);

        return response()->json(app(PresentObservatoryLiveService::class)->execute(
            $this->board($board, $companyId, $siteIds, $filters),
            $this->map($companyId, $siteIds, $filters),
            $this->events($board, $companyId, $siteIds, $filters)->paginate(20),
            'company.observatory.events.show',
            true,
            app(BuildInstallationRiskService::class)->execute($companyId, $filters->clientId, $siteIds),
        ));
    }

    public function rows(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ObservatoryEvent::class);

        $companyId = $this->companyId($request);
        $allowed = $this->allowedSites($request);
        $filters = ObservatoryFilters::fromRequest($request, $companyId, null, $allowed);
        $siteIds = $filters->siteIds($companyId, $allowed);
        $rows = $this->events(app(BuildObservatoryBoardService::class), $companyId, $siteIds, $filters)
            ->limit(PresentObservatoryLiveService::ROW_CAP + 1)
            ->get();

        return response()->json(app(PresentObservatoryLiveService::class)->capped(
            $rows,
            'company.observatory.events.show',
            true,
        ));
    }

    public function shiftPositions(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ObservatoryEvent::class);

        $companyId = $this->companyId($request);
        $allowed = $this->allowedSites($request);
        $filters = ObservatoryFilters::fromRequest($request, $companyId, null, $allowed);

        return response()->json([
            'shifts' => app(BuildObservatoryMapService::class)->positions(
                $companyId,
                $filters->clientId,
                $filters->siteIds($companyId, $allowed),
            ),
        ]);
    }

    public function shiftTrail(Request $request, int $shift): JsonResponse
    {
        $this->authorize('viewAny', ObservatoryEvent::class);

        $trail = app(BuildObservatoryMapService::class)->trail($this->companyId($request), null, $shift);
        abort_unless($trail !== null, 404);

        return response()->json($trail);
    }

    public function export(Request $request): BinaryFileResponse|\Illuminate\View\View|JsonResponse
    {
        $this->authorize('viewAny', ObservatoryEvent::class);

        return \App\Jobs\ExportObservatoryBoardJob::start($request, [
            'panel' => 'company',
            'company_id' => $this->companyId($request),
            'allowed' => $this->allowedSites($request),
        ], 'company.observatory.board.export.status', 'company.observatory.board.export.file');
    }

    public function exportStatus(Request $request, string $token): JsonResponse
    {
        $this->authorize('viewAny', ObservatoryEvent::class);

        return response()->json($this->exportState($request, $token));
    }

    public function exportFile(Request $request, string $token): BinaryFileResponse
    {
        $this->authorize('viewAny', ObservatoryEvent::class);
        $state = $this->exportState($request, $token);
        abort_unless(($state['status'] ?? '') === 'ready' && is_string($state['path'] ?? null) && is_file($state['path']), 404);

        return response()->download($state['path'], (string) $state['filename'])->deleteFileAfterSend();
    }

    /** @return array<string, mixed> */
    private function exportState(Request $request, string $token): array
    {
        $state = \Illuminate\Support\Facades\Cache::get(\App\Jobs\ExportObservatoryBoardJob::key($token));
        abort_unless(is_array($state) && (int) ($state['user_id'] ?? 0) === (int) $request->user()->id, 404);

        return [
            'status' => (string) ($state['status'] ?? 'queued'),
            'message' => (string) ($state['message'] ?? ''),
            'path' => $state['path'] ?? null,
            'filename' => $state['filename'] ?? null,
        ];
    }

    public function paint(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('observatory.events.update'), 403);

        $data = $request->validate([
            'chart' => ['required', 'in:sources,origins,trend'],
            'colors' => ['required', 'array'],
            'colors.*' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        app(ObservatoryChartPalette::class)->save(
            $this->companyId($request),
            (string) $data['chart'],
            $data['colors'],
        );

        return response()->json(['ok' => true]);
    }

    public function types(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $user?->can('observatory.view')
            || $user?->can('company.settings.view')
            || $user?->can('company.settings.manage'),
            403,
        );
        $companyId = $this->companyId($request);
        $screen = $this->riskScreen($request, $companyId);

        if ($request->boolean('fragment') && $screen['section'] === 'log') {
            return view('modules.observatory.partials.risk-report-log-results', [
                'reportLog' => $screen['reportLog'],
                'parameters' => $screen['parameters'],
            ]);
        }

        return redirect()->to(\App\Support\Company\SettingsCatalog::observatoryRisk(array_filter([
            'seccion' => $screen['section'] !== '' ? $screen['section'] : null,
            'eje' => $screen['section'] === 'catalogo' ? $screen['axis'] : null,
            'year' => $request->query('year'),
            'q' => $request->query('q'),
            'installation_id' => $request->query('installation_id'),
            'observatory_report_type_id' => $request->query('observatory_report_type_id'),
            'cell_band' => $request->query('cell_band'),
            'folio' => $request->query('folio'),
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'client_id' => $request->query('client_id'),
        ], fn (mixed $value): bool => $value !== null && $value !== '')));
    }

    /** @return array<string, mixed> */
    public function riskScreen(Request $request, int $companyId): array
    {
        $clients = $this->clients($companyId);
        $ensure = app(EnsureObservatoryReportTypesService::class);
        $anchor = $clients->first();
        if ($anchor instanceof Client) {
            $ensure->execute($anchor);
        }

        $crimes = app(ManageObservatoryCrimeFiguresService::class);
        $year = $request->integer('year');
        if (! in_array($year, $crimes->years(), true)) {
            $year = (int) now()->year;
        }
        $section = (string) $request->query('seccion', '');
        if (! in_array($section, ['', 'motor', 'catalogo', 'comunas', 'log'], true)) {
            $section = '';
        }
        $axis = $request->query('eje') === 'endogeno' ? 'endogeno' : 'exogeno';

        return [
            'section' => $section,
            'axis' => $axis,
            'filterClients' => $clients,
            'types' => ObservatoryReportType::query()
                ->where('security_company_id', $companyId)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'nextColor' => $anchor instanceof Client ? $ensure->nextColor($anchor) : '#94a3b8',
            'storeClient' => $anchor,
            'canEdit' => $request->user()?->can('company.settings.manage') ?? false,
            'parameters' => RiskModelParameter::forCompany($companyId),
            'riskAudits' => $section === 'motor'
                ? RiskModelAuditLog::query()
                    ->where('security_company_id', $companyId)
                    ->with('user:id,name')
                    ->latest('id')
                    ->get()
                : collect(),
            'crimeTypes' => $crimes->types($companyId),
            'crimeLockedIds' => $crimes->typeIdsWithFigures($companyId),
            'crimeYear' => $year,
            'crimeYears' => $crimes->years(),
            'crimeGrid' => $crimes->grid($companyId, $year),
            'crimeComunas' => app(CaliComunaLayer::class)->catalog(),
            'crimeVeredas' => CaliVeredaCatalog::all(),
            'reportLog' => $section === 'log'
                ? app(BuildInstallationRiskService::class)->reportLog($companyId, $this->logFilters($request))
                : null,
            'logSites' => $section === 'log'
                ? Installation::query()
                    ->withoutGlobalScopes()
                    ->whereHas('client', fn ($query) => $query->where('security_company_id', $companyId))
                    ->orderBy('name')
                    ->orderBy('id')
                    ->get(['id', 'name'])
                : collect(),
        ];
    }

    public function show(Request $request, ObservatoryEvent $event): View
    {
        $event->load(['client', 'installation', 'reports.reportType', 'reports.reportedBy', 'statusLogs.user', 'closedBy']);
        $this->assertCompany($request, $event);
        $this->authorize('view', $event);
        $canUpdate = $request->user()?->can('update', $event) ?? false;
        $open = $event->status !== ObservatoryEventStatus::Cerrado;

        return view('modules.observatory.company.show', [
            'event' => $event,
            'canUpdateStatus' => $canUpdate,
            'canMove' => $canUpdate && $open,
            'statuses' => ObservatoryEventStatus::options(),
            'moveOptions' => $canUpdate && $open
                ? $this->moves->destinations($event, $this->companyId($request))
                : [],
            'folioMap' => app(BuildObservatoryMapService::class)->forEvent($event),
        ]);
    }

    public function updateStatus(Request $request, ObservatoryEvent $event): RedirectResponse
    {
        $this->assertCompany($request, $event);
        $this->authorize('update', $event);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::enum(ObservatoryEventStatus::class)],
            'note' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $target = ObservatoryEventStatus::from($validated['status']);
        $was = $event->status;

        try {
            $this->statuses->execute($event, $target, $request->user(), (string) $validated['note']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        $message = match (true) {
            $was === $target && $target === ObservatoryEventStatus::EnAtencion => 'Observación agregada.',
            $target === ObservatoryEventStatus::Cerrado => 'Folio cerrado.',
            default => 'Folio en atención.',
        };

        return redirect()->route('company.observatory.events.show', $event)->with('success', $message);
    }

    public function move(Request $request, ObservatoryEvent $event, ObservatoryReport $report): RedirectResponse
    {
        $this->assertCompany($request, $event);
        $this->authorize('update', $event);
        abort_unless((int) $report->event_id === (int) $event->id, 404);

        $validated = $request->validate([
            'installation_id' => ['required', 'integer', 'exists:installations,id'],
            'destination' => ['required', 'string', 'max:20'],
            'note' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        try {
            $target = $this->moves->execute(
                $event,
                $report,
                $request->user(),
                (string) $validated['note'],
                (int) $validated['installation_id'],
                (string) $validated['destination'],
            );
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        $event->refresh();
        $message = 'Reporte '.$report->code().' pasó a '.$target->folio().'.';
        if ($event->status === ObservatoryEventStatus::Cerrado) {
            $message .= ' Este folio se cerró porque quedó sin reportes.';
        }

        return redirect()->route('company.observatory.events.show', $event)->with('success', $message);
    }

    /**
     * Colaborador con clientes o instalaciones puntuales: solo esas. Admin de empresa: todas (null).
     *
     * @return list<int>|null
     */
    private function allowedSites(Request $request): ?array
    {
        $user = $request->user();

        return $user?->hasRole('colaborador') ? ($user->assignedInstallationIds() ?? []) : null;
    }

    /** @param  list<int>|null  $siteIds */
    private function events(BuildObservatoryBoardService $board, int $companyId, ?array $siteIds, ObservatoryFilters $filters)
    {
        return $filters->applySearch(
            $board->scoped($companyId, $filters->clientId, $siteIds, $filters->from, $filters->to, $filters->status, $filters->typeIds)
                ->with(['client', 'installation', 'latestReport.reportType']),
            true,
        )->orderByDesc('opened_at');
    }

    /**
     * @param  list<int>|null  $siteIds
     * @return array<string, mixed>
     */
    private function board(BuildObservatoryBoardService $board, int $companyId, ?array $siteIds, ObservatoryFilters $filters): array
    {
        return $board->execute(
            $companyId,
            $filters->clientId,
            $siteIds,
            $filters->from,
            $filters->to,
            $filters->grain(),
            $filters->status,
            $filters->typeIds,
        );
    }

    /**
     * @param  list<int>|null  $siteIds
     * @return array<string, mixed>
     */
    private function map(int $companyId, ?array $siteIds, ObservatoryFilters $filters): array
    {
        return app(BuildObservatoryMapService::class)->execute(
            $companyId,
            $filters->clientId,
            $siteIds,
            'company.observatory.events.show',
            $filters->comuna,
            $filters->from,
            $filters->to,
            $filters->status,
            $filters->typeIds,
        );
    }

    /**
     * Opciones del modal «Filtros»: clientes + instalaciones (buscador), tipos y comunas.
     *
     * @param  Collection<int, Client>  $clients
     * @return array<string, mixed>
     */
    private function filterOptions(int $companyId, Collection $clients, ObservatoryFilters $filters): array
    {
        $sites = Installation::query()
            ->withoutGlobalScopes()
            ->whereIn('client_id', $clients->pluck('id'))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'client_id', 'dane_code']);
        $clientNames = $clients->pluck('name', 'id');

        $places = $clients->map(fn (Client $client): array => [
            'value' => 'client:'.$client->id,
            'label' => $client->name,
            'hint' => 'Cliente',
        ])->values()->all();
        foreach ($sites as $site) {
            $places[] = [
                'value' => 'site:'.$site->id,
                'label' => $site->name,
                'hint' => trim(($clientNames[$site->client_id] ?? '').($site->dane_code ? ' · DANE '.$site->dane_code : '')),
            ];
        }

        return [
            'places' => $places,
            'types' => collect(ObservatoryReportType::catalogForScope($companyId, $filters->clientId))
                ->map(fn (array $type): array => ['value' => $type['slug'], 'label' => $type['name']])->values()->all(),
            'comunas' => app(CaliComunaLayer::class)->catalog(),
        ];
    }

    /** @return array<string, mixed> */
    private function logFilters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'installation_id' => $request->integer('installation_id'),
            'observatory_report_type_id' => $request->integer('observatory_report_type_id'),
            'cell_band' => (string) $request->query('cell_band', ''),
            'folio' => (string) $request->query('folio', ''),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];
    }

    private function assertCompany(Request $request, ObservatoryEvent $event): void
    {
        $event->loadMissing('client');
        abort_unless((int) $event->client?->security_company_id === $this->companyId($request), 404);
    }

    private function companyId(Request $request): int
    {
        return app(ActingCompanyResolver::class)->requireId($request->user());
    }

    /** @return Collection<int, Client> */
    private function clients(int $companyId)
    {
        return Client::query()
            ->where('security_company_id', $companyId)
            ->where('is_active', true)
            ->where('has_observatory', true)
            ->whereNotNull('slug')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'security_company_id']);
    }
}
