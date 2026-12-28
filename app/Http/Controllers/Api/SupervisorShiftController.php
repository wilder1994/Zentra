<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Supervision\Data\OpenSupervisorShiftInput;
use App\Domain\Supervision\Data\RecordSupervisorShiftReviewInput;
use App\Enums\SupervisorChecklistKind;
use App\Enums\SupervisorShiftStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CloseSupervisorShiftRequest;
use App\Http\Requests\Api\OpenSupervisorShiftRequest;
use App\Http\Requests\Api\StoreSupervisorShiftReviewRequest;
use App\Models\SupervisorChecklistItem;
use App\Models\SupervisorFleetVehicle;
use App\Models\SupervisorShift;
use App\Models\SupervisorShiftLocation;
use App\Models\SupervisorShiftReview;
use App\Models\SupervisorShiftTemplate;
use App\Models\SupervisorZone;
use App\Services\Auth\BindSupervisorDevice;
use App\Services\Auth\FindUserByLogin;
use App\Services\Company\BuildSupervisorOfflinePackService;
use App\Services\Company\CloseSupervisorShiftService;
use App\Services\Company\LookupSupervisorVisitService;
use App\Services\Company\ManageSupervisorShiftService;
use App\Services\Company\OpenSupervisorShiftService;
use App\Services\Ops\NotifyOpsSurface;
use App\Services\Company\RecordSupervisorFieldLogService;
use App\Services\Company\RecordSupervisorProReviewService;
use App\Services\Company\RefreshLateSyncedShiftService;
use App\Services\Company\SaveSupervisorShiftCloseDraftService;
use App\Services\Company\SeedSupervisorIntakeDefaultsService;
use App\Services\Ops\TriggerPanicService;
use App\Support\Auth\LoginUsernameRules;
use App\Support\Company\CompanyServiceAccess;
use App\Support\Supervision\SupervisorCaptureTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class SupervisorShiftController extends Controller
{
    public function __construct(
        private readonly ManageSupervisorShiftService $shiftService,
        private readonly OpenSupervisorShiftService $openShift,
        private readonly CloseSupervisorShiftService $closeShift,
        private readonly RecordSupervisorProReviewService $reviewService,
        private readonly RecordSupervisorFieldLogService $logService,
        private readonly SeedSupervisorIntakeDefaultsService $intakeDefaults,
        private readonly LookupSupervisorVisitService $visitLookup,
        private readonly FindUserByLogin $findUserByLogin,
        private readonly BuildSupervisorOfflinePackService $offlinePack,
        private readonly TriggerPanicService $panic,
        private readonly BindSupervisorDevice $deviceBinding,
        private readonly RefreshLateSyncedShiftService $lateSync,
        private readonly SaveSupervisorShiftCloseDraftService $closeDrafts,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'login' => 'nullable|string|max:255',
            'email' => 'nullable|string|max:255',
            'password' => 'required',
            'device_name' => 'nullable|string|max:100',
            'device_id' => 'nullable|string|min:8|max:100',
            'device_label' => 'nullable|string|max:150',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $login = trim((string) ($request->input('login') ?: $request->input('email')));
        if ($login === '') {
            throw ValidationException::withMessages([
                'login' => ['Indique el usuario o el correo.'],
            ]);
        }

        $user = $this->findUserByLogin->execute($login)?->load('securityCompany');

        if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
            throw ValidationException::withMessages([
                'login' => ['Credenciales inválidas.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'login' => ['Esta cuenta está desactivada.'],
            ]);
        }

        $user->loadMissing('securityCompany');
        if (CompanyServiceAccess::isCut($user->securityCompany)) {
            throw ValidationException::withMessages([
                'login' => [CompanyServiceAccess::DENIED],
            ]);
        }

        if (! $user->hasRole('supervisor') || $user->security_company_id === null) {
            abort(403, 'Esta cuenta no es de supervisor.');
        }

        $company = $user->securityCompany;
        if ($company === null || ! $company->hasSupervisionPackage()) {
            abort(403, 'La empresa no tiene Supervisión.');
        }

        $deviceId = trim((string) $request->input('device_id'));
        if ($deviceId === '') {
            throw ValidationException::withMessages([
                'login' => ['Actualiza la app de campo para continuar.'],
            ]);
        }

        $blocked = $this->deviceBinding->check(
            $user,
            $deviceId,
            $request->filled('device_label') ? (string) $request->input('device_label') : null,
            $request->filled('latitude') ? (float) $request->input('latitude') : null,
            $request->filled('longitude') ? (float) $request->input('longitude') : null,
        );
        if ($blocked !== null) {
            return response()->json($blocked, 423);
        }

        $user->tokens()->where('is_integration', false)->delete();
        $token = $user->createToken($request->string('device_name')->toString() ?: 'supervision-pro')->plainTextToken;

        return response()->json([
            'token' => $token,
            'must_change_password' => (bool) $user->must_change_password,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'company_id' => $user->security_company_id,
            ],
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'username' => LoginUsernameRules::forChange($user),
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'username.regex' => 'Use el formato nombre.apellido.1234.',
            'username.not_in' => 'El usuario debe ser distinto al temporal.',
            'username.unique' => 'Ese usuario ya existe.',
        ]);

        if (Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['La nueva contraseña debe ser distinta a la actual.'],
            ]);
        }

        $user->update([
            'username' => $validated['username'],
            'password' => $validated['password'],
            'must_change_password' => false,
        ]);

        return response()->json([
            'ok' => true,
            'username' => $user->username,
        ]);
    }

    public function current(Request $request): JsonResponse
    {
        $shift = $this->shiftService->currentFor($request->user());
        if ($shift !== null) {
            $shift->load(['fleetVehicle', 'zone', 'shiftTemplate', 'user']);
        }

        $latestReview = $shift?->reviews()->latest('id')->with(['client:id,name', 'supervisorPost.installation:id,name', 'employee'])->first();

        return response()->json([
            'shift' => $shift,
            'supervisor' => [
                'id' => $request->user()->id,
                'name' => $request->user()->name,
                'has_selfie' => $shift?->km_start_selfie_path !== null,
            ],
            'current_review' => $latestReview !== null ? $this->reviewPayload($latestReview) : null,
            'activity' => $shift !== null ? $this->logService->activityFor($shift) : null,
            'close_draft' => $this->closeDrafts->payload($shift),
        ]);
    }

    public function saveCloseDraft(Request $request): JsonResponse
    {
        $data = $request->validate([
            'km_end' => ['nullable', 'integer', 'min:0'],
            'odometer_photo' => ['nullable', 'image', 'max:5120'],
            'selfie_photo' => ['nullable', 'image', 'max:5120'],
        ]);

        $draft = $this->closeDrafts->execute($request->user(), [
            'km_end' => array_key_exists('km_end', $data) ? ($data['km_end'] !== null ? (int) $data['km_end'] : null) : null,
            'odometer_photo' => $request->file('odometer_photo'),
            'selfie_photo' => $request->file('selfie_photo'),
        ]);

        return response()->json([
            'close_draft' => [
                'km_end' => $draft->km_end,
                'has_odometer' => is_string($draft->odometer_path) && $draft->odometer_path !== '',
                'has_selfie' => is_string($draft->selfie_path) && $draft->selfie_path !== '',
            ],
        ]);
    }

    public function closeDraftPhoto(Request $request, string $kind): BinaryFileResponse
    {
        $shift = $this->shiftService->currentFor($request->user());
        abort_if($shift === null, 404);
        $draft = \App\Models\SupervisorShiftCloseDraft::query()
            ->where('supervisor_shift_id', $shift->id)
            ->where('user_id', $request->user()->id)
            ->first();
        $path = $kind === 'selfie' ? $draft?->selfie_path : $draft?->odometer_path;
        abort_if(! is_string($path) || $path === '' || ! Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, max-age=60',
        ]);
    }

    public function sites(Request $request): JsonResponse
    {
        return response()->json(['sites' => $this->visitLookup->sites($request->user())]);
    }

    public function offlinePack(Request $request): JsonResponse
    {
        return response()->json($this->offlinePack->execute($request->user(), $request->integer('app_build')));
    }

    public function posts(Request $request): JsonResponse
    {
        $request->validate([
            'client_id' => ['required', 'integer'],
            'q' => ['nullable', 'string', 'max:80'],
        ]);

        return response()->json([
            'posts' => $this->visitLookup->posts(
                $request->user(),
                (int) $request->integer('client_id'),
                (string) $request->string('q'),
            ),
        ]);
    }

    public function guards(Request $request): JsonResponse
    {
        $request->validate([
            'document' => ['required', 'string', 'max:30'],
        ]);

        return response()->json([
            'guards' => $this->visitLookup->guards($request->user(), (string) $request->string('document')),
        ]);
    }

    public function startSelfie(Request $request): BinaryFileResponse
    {
        $shift = $this->shiftService->currentFor($request->user());
        abort_if($shift === null || $shift->km_start_selfie_path === null, 404);
        abort_unless(Storage::disk('local')->exists($shift->km_start_selfie_path), 404);

        return response()->file(Storage::disk('local')->path($shift->km_start_selfie_path), [
            'Cache-Control' => 'private, max-age=120',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    public function intake(Request $request): JsonResponse
    {
        $companyId = (int) $request->user()->security_company_id;
        $this->intakeDefaults->execute($companyId);

        $vehicles = app(\App\Services\Company\SupervisorFleetVehicleAccess::class)
            ->visibleToSupervisor($request->user())
            ->with('documents')
            ->orderBy('plate')
            ->get();

        $zones = SupervisorZone::query()
            ->where('security_company_id', $companyId)
            ->active()
            ->get(['id', 'name']);

        $templates = SupervisorShiftTemplate::query()
            ->where('security_company_id', $companyId)
            ->active()
            ->get();

        return response()->json([
            'zones' => $zones->map(fn (SupervisorZone $zone) => [
                'id' => $zone->id,
                'name' => $zone->name,
            ])->values()->all(),
            'shift_templates' => $templates->map(fn (SupervisorShiftTemplate $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'starts_at' => $template->starts_at,
                'ends_at' => $template->ends_at,
                'schedule' => $template->scheduleLabel(),
            ])->values()->all(),
            'ppe' => $this->checklistList($companyId, SupervisorChecklistKind::Ppe),
            'vehicle_check' => $this->checklistList($companyId, SupervisorChecklistKind::Vehicle),
            'vehicles' => $vehicles->map(function (SupervisorFleetVehicle $vehicle) {
                $status = \App\Support\Supervision\SupervisorFleetDocumentStatus::forVehicle($vehicle);
                $docs = $vehicle->documents->keyBy(fn ($doc) => $doc->kind->value);

                return [
                    'id' => $vehicle->id,
                    'plate' => $vehicle->plate,
                    'label' => $vehicle->displayName(),
                    'brand' => $vehicle->brand,
                    'line' => $vehicle->line,
                    'model' => $vehicle->model,
                    'owner_type' => $vehicle->owner_type->value,
                    'soat_expires_at' => $vehicle->soat_expires_at?->toDateString(),
                    'technical_review_expires_at' => $vehicle->technical_review_expires_at?->toDateString(),
                    'has_soat_pdf' => filled($docs->get('soat')?->pdf_path),
                    'has_technical_review_pdf' => filled($docs->get('technical_review')?->pdf_path),
                    'last_km' => $vehicle->last_km,
                    'documents' => $status,
                ];
            })->values()->all(),
            'first_vehicle' => $vehicles->isEmpty(),
        ]);
    }

    public function open(OpenSupervisorShiftRequest $request): JsonResponse
    {
        $vehicle = $request->input('vehicle', []);
        try {
            $shift = $this->openShift->execute(
                $request->user(),
                new OpenSupervisorShiftInput(
                    shiftTemplateId: (int) $request->validated('shift_template_id'),
                    zoneId: (int) $request->validated('zone_id'),
                    kmStart: (int) $request->validated('km_start'),
                    ppeChecklist: $request->validated('ppe_checklist'),
                    vehicleChecklist: $request->validated('vehicle_checklist'),
                    odometerPhoto: $request->file('odometer_photo'),
                    selfiePhoto: $request->file('selfie_photo'),
                    vehicleId: $request->validated('vehicle_id') !== null ? (int) $request->validated('vehicle_id') : null,
                    plate: $vehicle['plate'] ?? null,
                    brand: $vehicle['brand'] ?? null,
                    line: $vehicle['line'] ?? null,
                    model: $vehicle['model'] ?? null,
                    color: $vehicle['color'] ?? null,
                    type: $vehicle['type'] ?? null,
                    displacementCc: isset($vehicle['displacement_cc']) && $vehicle['displacement_cc'] !== '' ? (int) $vehicle['displacement_cc'] : null,
                    soatExpiresAt: $vehicle['soat_expires_at'] ?? null,
                    technicalReviewExpiresAt: $vehicle['technical_review_expires_at'] ?? null,
                    ownerType: $vehicle['owner_type'] ?? null,
                ),
            );
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Revise los datos e inténtelo de nuevo.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json(['shift' => $shift], 201);
    }

    public function ping(Request $request): JsonResponse
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'accuracy' => ['nullable', 'numeric'],
            'client_event_id' => ['nullable', 'uuid'],
            'pending_outbox' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'screen_on' => ['nullable', 'boolean'],
            'source' => ['nullable', 'in:app,apk'],
            'recorded_at' => ['nullable', 'date'],
        ]);

        $at = SupervisorCaptureTime::parse($data['recorded_at'] ?? null);
        $shift = $this->shiftService->shiftForCapture($request->user(), $at);
        abort_if($shift === null, 422, 'No hay turno abierto.');

        $point = $this->storePing($shift, $data, $at);
        if ($point->wasRecentlyCreated) {
            app(NotifyOpsSurface::class)->supervisionMap(
                (int) $shift->security_company_id,
                $request->user()->name,
                $this->pingPoint($shift, $point),
            );
        }
        if (isset($data['pending_outbox']) && $shift->isOpen()) {
            $shift->update(['pending_outbox_count' => max(0, (int) $data['pending_outbox'])]);
        }
        if (! $shift->isOpen()) {
            $this->lateSync->execute($shift);
        }

        return response()->json(['location' => $point]);
    }

    /**
     * Lote de GPS guardado en el celular. Cada punto se guarda o se devuelve en `drop`
     * para que un rechazo no deje la cola trabada. Un fallo inesperado no entra en `drop`.
     */
    public function pings(Request $request): JsonResponse
    {
        $raw = $request->input('points');
        $points = is_array($raw) ? array_slice($raw, 0, 300) : [];
        $user = $request->user();
        $stored = 0;
        $drop = [];
        $late = [];
        $moved = null;
        $lastPoint = null;
        $rules = [
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'accuracy' => ['nullable', 'numeric'],
            'client_event_id' => ['nullable', 'uuid'],
            'screen_on' => ['nullable', 'boolean'],
            'source' => ['nullable', 'in:app,apk'],
            'recorded_at' => ['nullable', 'date'],
        ];
        foreach ($points as $row) {
            $eventId = is_array($row) && is_string($row['client_event_id'] ?? null) ? $row['client_event_id'] : null;
            if (! is_array($row)) {
                continue;
            }
            $validator = Validator::make($row, $rules);
            if ($validator->fails()) {
                if ($eventId !== null) {
                    $drop[] = $eventId;
                }
                continue;
            }
            $data = $validator->validated();
            try {
                $at = SupervisorCaptureTime::parse($data['recorded_at'] ?? null);
                $shift = $this->shiftService->shiftForCapture($user, $at);
                if ($shift === null) {
                    if ($eventId !== null) {
                        $drop[] = $eventId;
                    }
                    continue;
                }
                $point = $this->storePing($shift, $data, $at);
                $stored++;
                if ($eventId !== null) {
                    $drop[] = $eventId;
                }
                if ($point->wasRecentlyCreated) {
                    $moved = $shift;
                    $lastPoint = $point;
                }
                if (! $shift->isOpen()) {
                    $late[$shift->id] = $shift;
                }
            } catch (ValidationException) {
                if ($eventId !== null) {
                    $drop[] = $eventId;
                }
            }
        }
        if ($moved instanceof SupervisorShift && $lastPoint !== null) {
            app(NotifyOpsSurface::class)->supervisionMap(
                (int) $moved->security_company_id,
                $user->name,
                $this->pingPoint($moved, $lastPoint),
            );
        }
        foreach ($late as $shift) {
            $this->lateSync->execute($shift);
        }

        return response()->json([
            'stored' => $stored,
            'open' => $this->shiftService->currentFor($user) !== null,
            'drop' => array_values(array_unique($drop)),
        ]);
    }

    /** @return array{shift_id: int, lat: float, lng: float, at: ?string} */
    private function pingPoint(SupervisorShift $shift, SupervisorShiftLocation $point): array
    {
        return [
            'shift_id' => (int) $shift->id,
            'lat' => (float) $point->latitude,
            'lng' => (float) $point->longitude,
            'at' => $point->recorded_at?->toIso8601String(),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function storePing(SupervisorShift $shift, array $data, ?CarbonImmutable $at): SupervisorShiftLocation
    {
        return $this->shiftService->ping(
            $shift,
            (float) $data['latitude'],
            (float) $data['longitude'],
            isset($data['accuracy']) ? (float) $data['accuracy'] : null,
            (string) ($data['source'] ?? 'app'),
            isset($data['client_event_id']) ? (string) $data['client_event_id'] : null,
            null,
            array_key_exists('screen_on', $data) ? (bool) $data['screen_on'] : null,
            $at,
        );
    }

    public function close(CloseSupervisorShiftRequest $request): JsonResponse
    {
        $eventId = $request->validated('client_event_id');
        if (is_string($eventId) && $eventId !== '') {
            $replay = SupervisorShift::query()
                ->where('user_id', $request->user()->id)
                ->where('close_client_event_id', $eventId)
                ->first();
            if ($replay !== null) {
                $this->closeDrafts->forget($replay);

                return response()->json(['shift' => $replay]);
            }
        }

        $shift = $this->shiftService->currentFor($request->user());
        $targetId = (int) ($request->validated('shift_id') ?? 0);
        if ($shift !== null && $targetId > 0 && (int) $shift->id !== $targetId) {
            // Cierre guardado en el teléfono de un turno anterior: no debe cerrar el turno nuevo.
            $shift = null;
        }
        if ($shift === null) {
            $systemClosed = SupervisorShift::query()
                ->when($targetId > 0, fn ($q) => $q->whereKey($targetId))
                ->where('user_id', $request->user()->id)
                ->where('closed_by_system', true)
                ->whereNull('close_client_event_id')
                ->where('ended_at', '>=', now()->subHours(SupervisorCaptureTime::LATE_SYNC_HOURS))
                ->latest('ended_at')
                ->first();
            if ($systemClosed === null && $targetId > 0) {
                $already = SupervisorShift::query()
                    ->where('user_id', $request->user()->id)
                    ->whereKey($targetId)
                    ->where('status', SupervisorShiftStatus::Closed)
                    ->first();
                if ($already !== null) {
                    return response()->json(['shift' => $already]);
                }
            }
            abort_if($systemClosed === null, 422, 'No hay turno abierto.');

            $attached = $this->closeShift->attachToSystemClosed(
                $systemClosed,
                (int) $request->validated('km_end'),
                $request->file('odometer_photo'),
                $request->file('selfie_photo'),
                is_string($eventId) && $eventId !== '' ? $eventId : null,
            );
            $this->closeDrafts->forget($attached);

            return response()->json(['shift' => $attached]);
        }

        $closed = $this->closeShift->execute(
            $shift,
            (int) $request->validated('km_end'),
            $request->file('odometer_photo'),
            $request->file('selfie_photo'),
            is_string($eventId) && $eventId !== '' ? $eventId : null,
        );
        $this->closeDrafts->forget($closed);

        return response()->json(['shift' => $closed]);
    }

    public function review(StoreSupervisorShiftReviewRequest $request): JsonResponse
    {
        $at = SupervisorCaptureTime::parse($request->validated('recorded_at'));
        $shift = $this->shiftService->shiftForCapture($request->user(), $at);
        abort_if($shift === null, 422, 'No hay turno abierto.');

        $review = $this->reviewService->execute(
            $shift,
            new RecordSupervisorShiftReviewInput(
                clientId: (int) $request->validated('client_id'),
                supervisorPostId: (int) $request->validated('supervisor_post_id'),
                employeeId: (int) $request->validated('employee_id'),
                notes: (string) ($request->validated('notes') ?? ''),
                hasNovelty: (bool) $request->validated('has_novelty'),
                guardPhoto: $request->file('guard_photo'),
                latitude: (float) $request->validated('latitude'),
                longitude: (float) $request->validated('longitude'),
                logs: $request->validated('logs') ?? [],
                logPhotos: is_array($request->file('log_photos')) ? $request->file('log_photos') : [],
                clientEventId: $request->validated('client_event_id'),
                recordedAt: $at,
                appBuild: (int) ($request->validated('app_build') ?? 0),
            ),
        );
        if (! $shift->isOpen()) {
            $this->lateSync->execute($shift);
        }

        return response()->json([
            'review' => $this->reviewPayload($review),
            'activity' => $this->logService->activityFor($shift),
            'discarded_trainings' => $this->reviewService->discardedTrainings(),
        ], 201);
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function checklistList(int $companyId, SupervisorChecklistKind $kind): array
    {
        $rows = [];
        foreach (SupervisorChecklistItem::keyedLabels($companyId, $kind) as $key => $label) {
            $rows[] = ['key' => $key, 'label' => $label];
        }

        return $rows;
    }

    public function panic(Request $request): JsonResponse
    {
        abort_if($this->shiftService->currentFor($request->user()) === null, 422, 'No hay turno abierto.');

        $data = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'note' => ['nullable', 'string', 'max:240'],
        ]);

        $this->panic->execute(
            $request->user(),
            isset($data['latitude']) ? (float) $data['latitude'] : null,
            isset($data['longitude']) ? (float) $data['longitude'] : null,
            (string) ($data['note'] ?? ''),
        );

        return response()->json(['ok' => true], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function reviewPayload(SupervisorShiftReview $review): array
    {
        $review->loadMissing(['client:id,name', 'employee', 'supervisorPost.installation:id,name']);
        $post = $review->supervisorPost;

        return [
            'id' => $review->id,
            'client_id' => $review->client_id,
            'client_name' => $review->client?->name,
            'supervisor_post_id' => $review->supervisor_post_id,
            'post_name' => $post?->name,
            'installation_name' => $post?->installation?->name,
            'employee_id' => $review->employee_id,
            'employee_name' => $review->employee?->fullName(),
            'employee_document' => $review->employee?->document_number,
            'has_novelty' => $review->has_novelty,
            'notes' => $review->notes,
            'latitude' => $review->latitude !== null ? (float) $review->latitude : null,
            'longitude' => $review->longitude !== null ? (float) $review->longitude : null,
            'recorded_at' => $review->recorded_at?->toIso8601String(),
        ];
    }
}
