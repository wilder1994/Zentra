<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\ObservatoryEventStatus;
use App\Enums\ObservatoryReporterRole;
use App\Enums\ObservatoryReportSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreObservatoryApiReportRequest;
use App\Models\Client;
use App\Models\Installation;
use App\Models\InstallationRiskAlert;
use App\Models\ObservatoryEvent;
use App\Models\User;
use App\Services\Observatory\BuildInstallationRiskService;
use App\Services\Observatory\BuildObservatoryBoardService;
use App\Services\Observatory\EnsureObservatoryReportTypesService;
use App\Services\Observatory\PresentObservatoryApiService;
use App\Services\Observatory\ResolveObservatoryApiScopeService;
use App\Services\Observatory\StreamObservatoryEventsExport;
use App\Services\Observatory\SubmitObservatoryReportService;
use App\Services\Observatory\SyncInstallationRiskAlerts;
use App\Services\Observatory\UpdateObservatoryEventStatusService;
use App\Support\Auth\AssignableRoles;
use App\Support\Observatory\ObservatoryPhotoInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ObservatoryController extends Controller
{
    public function __construct(
        private readonly ResolveObservatoryApiScopeService $scope,
        private readonly BuildObservatoryBoardService $board,
        private readonly PresentObservatoryApiService $present,
        private readonly SubmitObservatoryReportService $submit,
        private readonly UpdateObservatoryEventStatusService $statuses,
        private readonly StreamObservatoryEventsExport $exports,
    ) {}

    public function events(Request $request): JsonResponse
    {
        $page = $this->eventQuery($request, $this->filters($request))
            ->with('reports')
            ->paginate(20)
            ->withQueryString();

        return response()->json([
            'data' => $page->getCollection()
                ->map(fn (ObservatoryEvent $event): array => $this->present->event($event))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Request $request, ObservatoryEvent $event): JsonResponse
    {
        $scope = $this->scope->execute($request->user(), $request->integer('client_id') ?: null);
        $this->assertEventInScope($event, $scope);
        $event->load(['installation', 'client', 'assignedTo', 'reports.reportType', 'statusLogs.user']);

        return response()->json([
            'event' => $this->present->event($event, true),
        ]);
    }

    public function board(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $scope = $this->scope->execute($request->user(), $filters['client_id']);

        return response()->json([
            'board' => $this->board->execute(
                $scope['company_id'],
                $scope['client_id'],
                $scope['installation_ids'],
                $filters['from'],
                $filters['to'],
            ),
        ]);
    }

    public function sites(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $scope = $this->scope->execute($request->user(), $filters['client_id']);
        $search = $filters['search'];

        $sites = Installation::query()
            ->withoutGlobalScopes()
            ->where('is_active', true)
            ->when($scope['client_id'] !== null, fn ($q) => $q->where('client_id', $scope['client_id']))
            ->when($scope['company_id'] !== null, fn ($q) => $q->whereHas(
                'client',
                fn ($c) => $c->where('security_company_id', $scope['company_id']),
            ))
            ->when($scope['installation_ids'] !== null, fn ($q) => $q->whereIn('id', $scope['installation_ids']))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('dane_code', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->limit(80)
            ->get(['id', 'client_id', 'name', 'dane_code', 'city', 'latitude', 'longitude']);

        $clientIds = $scope['client_id'] !== null
            ? [$scope['client_id']]
            : $sites->pluck('client_id')->all();
        $kindsByClient = app(EnsureObservatoryReportTypesService::class)->optionsByClient($clientIds);
        $kinds = [];
        foreach ($kindsByClient as $map) {
            $kinds = $kinds + $map;
        }

        return response()->json([
            'sites' => $sites->map(fn (Installation $site): array => $this->present->site($site))->all(),
            'kinds' => $kinds,
            'kinds_by_client' => $kindsByClient,
        ]);
    }

    public function store(StoreObservatoryApiReportRequest $request): JsonResponse
    {
        $created = $this->openReport($request);

        return response()->json(['report' => $created], 201);
    }

    public function storeEvent(StoreObservatoryApiReportRequest $request): JsonResponse
    {
        $created = $this->openReport($request);

        return response()->json([
            'folio' => $created['folio'],
            'merged' => $created['merged'],
            'report' => $created,
        ], 201);
    }

    public function update(Request $request, ObservatoryEvent $event): JsonResponse
    {
        $actor = $request->user();
        $scope = $this->scope->execute($actor, $request->integer('client_id') ?: null);
        $this->assertEventInScope($event, $scope);

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::enum(ObservatoryEventStatus::class)],
            'assigned_to_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'nota' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $changeStatus = array_key_exists('status', $validated) && $validated['status'] !== null;
        $changeAssignee = $request->exists('assigned_to_user_id');
        if (! $changeStatus && ! $changeAssignee) {
            throw ValidationException::withMessages([
                'status' => 'Indica el estado o el responsable.',
            ]);
        }

        $assigneeId = null;
        if ($changeAssignee) {
            $assigneeId = $validated['assigned_to_user_id'] ?? null;
            if ($assigneeId !== null) {
                $assignee = User::query()->whereKey((int) $assigneeId)->first();
                if (! $assignee instanceof User) {
                    throw ValidationException::withMessages([
                        'assigned_to_user_id' => 'Elige un responsable del alcance.',
                    ]);
                }
                $this->assertAssignee($assignee, $event);
                $assigneeId = (int) $assignee->id;
            }
        }

        $status = $changeStatus ? ObservatoryEventStatus::from((string) $validated['status']) : null;
        $event = $this->statuses->apply($event, $status, $actor, (string) $validated['nota'], $changeAssignee, $assigneeId);
        $event->load(['installation', 'client', 'assignedTo']);

        return response()->json([
            'event' => $this->present->event($event),
        ]);
    }

    public function risks(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $scope = $this->scope->execute($request->user(), $filters['client_id']);
        $companyId = $this->companyId($scope);
        $board = app(BuildInstallationRiskService::class)->execute(
            $companyId,
            $scope['client_id'],
            $scope['installation_ids'],
            'api',
        );
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $board['rows']);
        $alerts = app(SyncInstallationRiskAlerts::class)
            ->pending($companyId, $ids)
            ->groupBy(fn (InstallationRiskAlert $alert): int => (int) $alert->installation_id);

        $data = [];
        foreach ($board['rows'] as $row) {
            $siteId = (int) $row['id'];
            $data[] = [
                'installation_id' => $siteId,
                'name' => (string) $row['name'],
                'client' => (string) $row['client'],
                'band' => (string) $row['band'],
                'r_final' => $row['r_final'],
                'alerts' => ($alerts->get($siteId) ?? collect())->map(fn (InstallationRiskAlert $alert): array => [
                    'id' => (int) $alert->id,
                    'previous_band' => $alert->previous_band,
                    'new_band' => $alert->new_band,
                    'r_final' => (float) $alert->r_final,
                    'created_at' => $alert->created_at?->toIso8601String(),
                ])->values()->all(),
            ];
        }

        return response()->json(['data' => $data]);
    }

    public function export(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'format' => ['required', 'string', Rule::in(['json', 'csv'])],
        ]);
        $filters = $this->filters($request);
        $query = $this->eventQuery($request, $filters);

        return $validated['format'] === 'csv'
            ? $this->exports->csv($query)
            : $this->exports->json($query);
    }

    /**
     * @return array{0: ObservatoryReportSource, 1: ObservatoryReporterRole}
     */
    /**
     * @return array{id: int, event_id: int, folio: ?string, merged: bool}
     */
    private function openReport(StoreObservatoryApiReportRequest $request): array
    {
        $user = $request->user();
        abort_if($user->hasRole('company-admin') && ! $user->hasRole(AssignableRoles::CLIENT_ADMIN), 403, 'La empresa solo consulta el Observatorio.');

        $scope = $this->scope->execute($user, $request->integer('client_id') ?: null);
        $installationId = (int) $request->validated('installation_id');
        $this->assertInstallationInScope($installationId, $scope);

        $installation = Installation::query()
            ->withoutGlobalScopes()
            ->with('client')
            ->whereKey($installationId)
            ->where('is_active', true)
            ->first();

        if ($installation?->client === null) {
            throw ValidationException::withMessages([
                'installation_id' => 'Elige una instalación de tu alcance.',
            ]);
        }

        [$source, $role] = $this->writeOrigin($user, $installationId, $request->validated('reporter_role'));
        $anonymous = $request->boolean('is_anonymous');
        $before = ObservatoryEvent::query()
            ->where('client_id', $installation->client_id)
            ->where('installation_id', $installation->id)
            ->count();

        $report = $this->submit->execute($installation->client, [
            'installation_id' => $installationId,
            'kind' => (string) $request->validated('kind'),
            'body' => (string) $request->validated('body'),
            'is_anonymous' => $anonymous,
            'is_adult' => $request->exists('is_adult') ? $request->boolean('is_adult') : null,
            'minor_treatment_accepted' => $request->boolean('minor_treatment_accepted'),
            'source' => $source,
            'community_only' => false,
            'reporter_role' => $role,
            'reporter_name' => $anonymous ? null : ($request->validated('reporter_name') ?? $user->name),
            'reporter_phone' => $anonymous ? null : $request->validated('reporter_phone'),
            'reported_by' => $user,
            'photos' => ObservatoryPhotoInput::files($request, 2),
            'video' => ObservatoryPhotoInput::video($request),
            'latitude' => $request->validated('latitude'),
            'longitude' => $request->validated('longitude'),
        ], $request->ip());

        $report->load('event');
        $after = ObservatoryEvent::query()
            ->where('client_id', $installation->client_id)
            ->where('installation_id', $installation->id)
            ->count();

        return [
            'id' => (int) $report->id,
            'event_id' => (int) $report->event_id,
            'folio' => $report->event?->folio(),
            'merged' => $after === $before,
        ];
    }

    /**
     * @param  array{search: string, from: ?string, to: ?string, status: string, client_id: ?int, installation_id: ?int}  $filters
     * @return \Illuminate\Database\Eloquent\Builder<ObservatoryEvent>
     */
    private function eventQuery(Request $request, array $filters): \Illuminate\Database\Eloquent\Builder
    {
        $scope = $this->scope->execute($request->user(), $filters['client_id']);
        $query = $this->board->scoped(
            $scope['company_id'],
            $scope['client_id'],
            $scope['installation_ids'],
            $filters['from'],
            $filters['to'],
        )->with(['installation', 'client', 'assignedTo'])->withCount('reports');

        if ($filters['installation_id'] !== null) {
            $this->assertInstallationInScope($filters['installation_id'], $scope);
            $query->where('installation_id', $filters['installation_id']);
        }

        if ($filters['search'] !== '') {
            $query->where(function ($inner) use ($filters): void {
                $inner->where('title', 'like', '%'.$filters['search'].'%')
                    ->orWhereHas('installation', fn ($i) => $i->where('name', 'like', '%'.$filters['search'].'%')
                        ->orWhere('dane_code', 'like', '%'.$filters['search'].'%'));
            });
        }

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if ($filters['updated_since'] !== null) {
            $query->where('updated_at', '>=', $filters['updated_since']);
        }

        return $query->orderByDesc('opened_at');
    }

    /**
     * @param  array{company_id: ?int, client_id: ?int, installation_ids: ?list<int>}  $scope
     */
    private function companyId(array $scope): int
    {
        if ($scope['company_id'] !== null) {
            return $scope['company_id'];
        }

        $companyId = (int) Client::query()->whereKey((int) $scope['client_id'])->value('security_company_id');
        if ($companyId <= 0) {
            abort(403, 'Sin permiso para el Observatorio.');
        }

        return $companyId;
    }

    private function assertAssignee(User $assignee, ObservatoryEvent $event): void
    {
        if (! $assignee->is_active || ! $assignee->can('observatory.view') || ! $assignee->canAccessClient((int) $event->client_id)) {
            throw ValidationException::withMessages([
                'assigned_to_user_id' => 'Ese usuario no cubre este cliente.',
            ]);
        }

        $sites = $assignee->assignedInstallationIds();
        if ($sites !== null && ! in_array((int) $event->installation_id, $sites, true)) {
            throw ValidationException::withMessages([
                'assigned_to_user_id' => 'Ese usuario no cubre esta instalación.',
            ]);
        }
    }

    /**
     * @return array{0: ObservatoryReportSource, 1: ObservatoryReporterRole}
     */
    private function writeOrigin(User $user, int $installationId, mixed $requestedRole): array
    {
        $role = is_string($requestedRole) ? ObservatoryReporterRole::tryFrom($requestedRole) : null;
        if ($role instanceof ObservatoryReporterRole && $role->allowedFor(ObservatoryReportSource::Api)) {
            return [ObservatoryReportSource::Api, $role];
        }

        if ($user->hasRole(AssignableRoles::CLIENT_INSTALLATION_ADMIN)) {
            return [
                ObservatoryReportSource::Api,
                $user->isSiteSupport($installationId)
                    ? ObservatoryReporterRole::Apoyo
                    : ObservatoryReporterRole::Rector,
            ];
        }

        return [ObservatoryReportSource::Api, ObservatoryReporterRole::Integracion];
    }

    /**
     * @param  array{company_id: ?int, client_id: ?int, installation_ids: ?list<int>}  $scope
     */
    private function assertEventInScope(ObservatoryEvent $event, array $scope): void
    {
        $event->loadMissing('client');

        if ($scope['client_id'] !== null && (int) $event->client_id !== $scope['client_id']) {
            abort(404);
        }
        if ($scope['company_id'] !== null && (int) $event->client?->security_company_id !== $scope['company_id']) {
            abort(404);
        }
        if ($scope['installation_ids'] !== null && ! in_array((int) $event->installation_id, $scope['installation_ids'], true)) {
            abort(404);
        }
    }

    /**
     * @param  array{company_id: ?int, client_id: ?int, installation_ids: ?list<int>}  $scope
     */
    private function assertInstallationInScope(int $installationId, array $scope): void
    {
        $site = Installation::query()->withoutGlobalScopes()->with('client')->whereKey($installationId)->first();
        if ($site === null) {
            abort(422, 'Elige un colegio de tu alcance.');
        }
        if ($scope['client_id'] !== null && (int) $site->client_id !== $scope['client_id']) {
            abort(403, 'Ese colegio no es de tu cliente.');
        }
        if ($scope['company_id'] !== null && (int) $site->client?->security_company_id !== $scope['company_id']) {
            abort(403, 'Ese colegio no es de tu empresa.');
        }
        if ($scope['installation_ids'] !== null && ! in_array($installationId, $scope['installation_ids'], true)) {
            abort(403, 'Esa instalación no está en tu alcance.');
        }
    }

    /**
     * @return array{search: string, from: ?string, to: ?string, status: string, client_id: ?int, installation_id: ?int, updated_since: ?string}
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'status' => ['nullable', 'string', Rule::enum(ObservatoryEventStatus::class)],
            'client_id' => ['nullable', 'integer'],
            'installation_id' => ['nullable', 'integer'],
            'updated_since' => ['nullable', 'date'],
        ]);

        return [
            'search' => trim((string) ($validated['q'] ?? '')),
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'status' => (string) ($validated['status'] ?? ''),
            'client_id' => isset($validated['client_id']) ? (int) $validated['client_id'] : null,
            'installation_id' => isset($validated['installation_id']) ? (int) $validated['installation_id'] : null,
            'updated_since' => $validated['updated_since'] ?? null,
        ];
    }
}
