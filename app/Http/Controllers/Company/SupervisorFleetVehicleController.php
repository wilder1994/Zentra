<?php

declare(strict_types=1);

namespace App\Http\Controllers\Company;

use App\Enums\SupervisorFleetDocumentKind;
use App\Enums\SupervisorFleetOwnerType;
use App\Http\Controllers\Controller;
use App\Models\SupervisorFleetVehicle;
use App\Models\SupervisorShift;
use App\Models\User;
use App\Services\Company\SaveSupervisorFleetVehicleService;
use App\Services\Company\SupervisorFleetVehicleAccess;
use App\Support\Platform\ActingCompanyResolver;
use App\Support\Supervision\SupervisorFleetDocumentStatus;
use App\Support\Supervision\SupervisorFleetVehicleRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class SupervisorFleetVehicleController extends Controller
{
    public function __construct(
        private readonly SaveSupervisorFleetVehicleService $vehicles,
        private readonly SupervisorFleetVehicleAccess $access,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()?->can('company.fleet.view'), 403);
        $companyId = app(ActingCompanyResolver::class)->requireId($request->user());
        $hasRegistry = Schema::hasColumn('supervisor_fleet_vehicles', 'is_active')
            && Schema::hasColumn('supervisor_fleet_vehicles', 'archived_at');
        $view = $request->string('view')->toString() === 'archived' ? 'archived' : 'fleet';

        $vehicles = SupervisorFleetVehicle::query()
            ->where('security_company_id', $companyId)
            ->with(['ownerUser', 'documents'])
            ->withCount('shifts')
            ->orderBy('plate')
            ->get()
            ->map(function (SupervisorFleetVehicle $vehicle) {
                $vehicle->setAttribute('document_status', SupervisorFleetDocumentStatus::forVehicle($vehicle));

                return $vehicle;
            })
            ->sort(function (SupervisorFleetVehicle $left, SupervisorFleetVehicle $right): int {
                $rank = SupervisorFleetVehicleRegistry::rank(SupervisorFleetVehicleRegistry::stateKey($left))
                    <=> SupervisorFleetVehicleRegistry::rank(SupervisorFleetVehicleRegistry::stateKey($right));

                return $rank !== 0 ? $rank : strcasecmp((string) $left->plate, (string) $right->plate);
            })
            ->values();

        $fleet = $vehicles->filter(fn (SupervisorFleetVehicle $vehicle) => ! $vehicle->isArchived());
        $listed = $vehicles
            ->filter(fn (SupervisorFleetVehicle $vehicle) => $view === 'archived'
                ? $vehicle->isArchived()
                : ! $vehicle->isArchived())
            ->values();

        $kpis = [
            'total' => $fleet->count(),
            'cars' => $fleet->filter(fn (SupervisorFleetVehicle $vehicle) => $vehicle->typeKey() === 'carro')->count(),
            'motos' => $fleet->filter(fn (SupervisorFleetVehicle $vehicle) => $vehicle->typeKey() === 'moto')->count(),
            'company' => $fleet->filter(fn (SupervisorFleetVehicle $vehicle) => $vehicle->owner_type === SupervisorFleetOwnerType::Company)->count(),
            'users' => $fleet->filter(fn (SupervisorFleetVehicle $vehicle) => $vehicle->owner_type === SupervisorFleetOwnerType::User)->count(),
            'expired' => $fleet->filter(function (SupervisorFleetVehicle $vehicle) {
                $status = $vehicle->getAttribute('document_status');

                return (bool) ($status['blocked'] ?? false);
            })->count(),
        ];

        $owners = User::query()
            ->where('security_company_id', $companyId)
            ->where('is_active', true)
            ->role('supervisor')
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'document_number']);

        $currentOwnerIds = $vehicles
            ->filter(fn (SupervisorFleetVehicle $vehicle) => $vehicle->owner_type === SupervisorFleetOwnerType::User)
            ->pluck('owner_id')
            ->filter()
            ->unique()
            ->diff($owners->pluck('id'));

        if ($currentOwnerIds->isNotEmpty()) {
            $owners = $owners
                ->concat(
                    User::query()
                        ->where('security_company_id', $companyId)
                        ->whereIn('id', $currentOwnerIds)
                        ->get(['id', 'name', 'username', 'document_number'])
                )
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();
        }

        return view('modules.company.supervision.vehicles', [
            'vehicles' => $listed,
            'view' => $view,
            'kpis' => $kpis,
            'owners' => $owners,
            'ownerTypes' => SupervisorFleetOwnerType::cases(),
            'canAssignOwner' => $this->access->canAssignOwner($request->user()),
            'canManage' => $request->user()?->can('company.fleet.manage') ?? false,
            'hasRegistry' => $hasRegistry,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('company.fleet.manage'), 403);
        $companyId = app(ActingCompanyResolver::class)->requireId($request->user());
        $data = $this->validated($request, true);
        $data = $this->ownerPayload($request, $data, true);

        $this->vehicles->create($request->user(), $companyId, $data, $this->evidence($request));

        return redirect()->route('company.supervision.vehicles.index')->with('success', 'Vehículo registrado.');
    }

    public function update(Request $request, SupervisorFleetVehicle $vehicle): RedirectResponse
    {
        abort_unless($this->access->adminCanManage($request->user(), $vehicle), 403);
        $data = $this->validated($request, false);
        $data = $this->ownerPayload($request, $data, false);
        $this->vehicles->update($vehicle, $data, $request->user(), $this->evidence($request));

        return redirect()->route('company.supervision.vehicles.index')->with('success', 'Vehículo actualizado.');
    }

    public function history(Request $request, SupervisorFleetVehicle $vehicle): View
    {
        abort_unless($this->access->adminCanView($request->user(), $vehicle), 403);

        $shifts = SupervisorShift::query()
            ->where('supervisor_fleet_vehicle_id', $vehicle->id)
            ->with('user:id,name')
            ->orderByDesc('started_at')
            ->limit(40)
            ->get();

        return view('modules.company.supervision.partials.vehicle-history', [
            'vehicle' => $vehicle,
            'shifts' => $shifts,
        ]);
    }

    public function deactivate(Request $request, SupervisorFleetVehicle $vehicle): RedirectResponse
    {
        abort_unless($this->access->adminCanManage($request->user(), $vehicle), 403);

        try {
            $this->vehicles->setActive($vehicle, false);
        } catch (ValidationException $exception) {
            return redirect()->route('company.supervision.vehicles.index')->withErrors($exception->errors());
        }

        return redirect()->route('company.supervision.vehicles.index')->with('success', 'Vehículo desactivado.');
    }

    public function activate(Request $request, SupervisorFleetVehicle $vehicle): RedirectResponse
    {
        abort_unless($this->access->adminCanManage($request->user(), $vehicle), 403);

        try {
            $this->vehicles->setActive($vehicle, true);
        } catch (ValidationException $exception) {
            return redirect()->route('company.supervision.vehicles.index')->withErrors($exception->errors());
        }

        return redirect()->route('company.supervision.vehicles.index')->with('success', 'Vehículo activado.');
    }

    public function archive(Request $request, SupervisorFleetVehicle $vehicle): RedirectResponse
    {
        abort_unless($this->access->adminCanManage($request->user(), $vehicle), 403);

        try {
            $this->vehicles->archive($vehicle);
        } catch (ValidationException $exception) {
            return redirect()->route('company.supervision.vehicles.index')->withErrors($exception->errors());
        }

        return redirect()
            ->route('company.supervision.vehicles.index', ['view' => 'archived'])
            ->with('success', 'Vehículo archivado.');
    }

    public function restore(Request $request, SupervisorFleetVehicle $vehicle): RedirectResponse
    {
        abort_unless($this->access->adminCanManage($request->user(), $vehicle), 403);

        try {
            $this->vehicles->restore($vehicle);
        } catch (ValidationException $exception) {
            return redirect()->route('company.supervision.vehicles.index')->withErrors($exception->errors());
        }

        return redirect()->route('company.supervision.vehicles.index')->with('success', 'Vehículo desarchivado.');
    }

    public function destroy(Request $request, SupervisorFleetVehicle $vehicle): RedirectResponse
    {
        abort_unless($this->access->adminCanManage($request->user(), $vehicle), 403);

        try {
            $this->vehicles->deleteIfUnused($vehicle);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('company.supervision.vehicles.index')
                ->withErrors($exception->errors());
        }

        return redirect()->route('company.supervision.vehicles.index')->with('success', 'Vehículo eliminado.');
    }

    public function storeDocument(Request $request, SupervisorFleetVehicle $vehicle): RedirectResponse
    {
        abort_unless($this->access->adminCanManage($request->user(), $vehicle), 403);
        $data = $request->validate([
            'kind' => ['required', 'in:soat,technical_review'],
            'expires_at' => ['nullable', 'date'],
            'pdf' => ['required', 'file', 'mimes:pdf', 'max:5120'],
        ]);

        $this->vehicles->storePdf(
            $vehicle,
            $request->user(),
            SupervisorFleetDocumentKind::from($data['kind']),
            $request->file('pdf'),
            $data['expires_at'] ?? null,
        );

        return redirect()->route('company.supervision.vehicles.index')->with('success', 'Documento guardado.');
    }

    public function showDocument(Request $request, SupervisorFleetVehicle $vehicle, string $kind): BinaryFileResponse
    {
        abort_unless($this->access->adminCanView($request->user(), $vehicle), 403);
        $documentKind = SupervisorFleetDocumentKind::tryFrom($kind);
        abort_if($documentKind === null, 404);
        $document = $vehicle->documents()->where('kind', $documentKind)->first();
        abort_if($document === null || ! is_string($document->pdf_path) || ! Storage::disk('local')->exists($document->pdf_path), 404);

        return response()->file(Storage::disk('local')->path($document->pdf_path), [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /** @return array<string, UploadedFile> */
    private function evidence(Request $request): array
    {
        $evidence = [];
        foreach (SupervisorFleetDocumentKind::cases() as $kind) {
            $file = $request->file($kind->value.'_pdf');
            if ($file instanceof UploadedFile) {
                $evidence[$kind->value] = $file;
            }
        }

        return $evidence;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function ownerPayload(Request $request, array $data, bool $creating): array
    {
        if ($this->access->canAssignOwner($request->user())) {
            if ($creating && ! isset($data['owner_type'])) {
                $data['owner_type'] = SupervisorFleetOwnerType::Company->value;
            }

            if (($data['owner_type'] ?? null) === SupervisorFleetOwnerType::User->value && empty($data['owner_id'])) {
                throw ValidationException::withMessages([
                    'owner_id' => 'Seleccione el usuario de campo dueño del vehículo.',
                ]);
            }

            return $data;
        }

        unset($data['owner_type'], $data['owner_id']);
        if ($creating) {
            $data['owner_type'] = SupervisorFleetOwnerType::Company->value;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $rules = [
            'plate' => [$creating ? 'required' : 'sometimes', 'string', 'max:12'],
            'brand' => [$creating ? 'required' : 'sometimes', 'string', 'max:80'],
            'line' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:40'],
            'type' => ['nullable', 'in:carro,moto'],
            'displacement_cc' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'soat_expires_at' => ['nullable', 'date'],
            'technical_review_expires_at' => ['nullable', 'date'],
            'soat_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
            'technical_review_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
            '_vehicle_id' => ['nullable', 'integer'],
        ];
        if ($this->access->canAssignOwner($request->user())) {
            $rules['owner_type'] = [$creating ? 'required' : 'sometimes', 'in:company,user'];
            $rules['owner_id'] = ['nullable', 'integer'];
        }

        $request->merge([
            'type' => $request->input('type') === '' ? null : $request->input('type'),
            'displacement_cc' => $request->input('displacement_cc') === '' ? null : $request->input('displacement_cc'),
            'owner_id' => $request->input('owner_id') === '' ? null : $request->input('owner_id'),
        ]);

        return Arr::except($request->validate($rules), ['soat_pdf', 'technical_review_pdf', '_vehicle_id']);
    }
}
