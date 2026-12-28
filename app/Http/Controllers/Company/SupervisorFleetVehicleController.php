<?php

declare(strict_types=1);

namespace App\Http\Controllers\Company;

use App\Enums\SupervisorFleetDocumentKind;
use App\Enums\SupervisorFleetOwnerType;
use App\Http\Controllers\Controller;
use App\Models\SupervisorFleetVehicle;
use App\Models\User;
use App\Services\Company\SaveSupervisorFleetVehicleService;
use App\Services\Company\SupervisorFleetVehicleAccess;
use App\Support\Platform\ActingCompanyResolver;
use App\Support\Supervision\SupervisorFleetDocumentStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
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
        abort_unless($request->user()?->can('company.supervision.view'), 403);
        $companyId = app(ActingCompanyResolver::class)->requireId($request->user());

        $vehicles = SupervisorFleetVehicle::query()
            ->where('security_company_id', $companyId)
            ->with(['ownerUser', 'documents'])
            ->orderBy('plate')
            ->get()
            ->map(function (SupervisorFleetVehicle $vehicle) {
                $vehicle->setAttribute('document_status', SupervisorFleetDocumentStatus::forVehicle($vehicle));

                return $vehicle;
            });

        $alerts = $vehicles->filter(function (SupervisorFleetVehicle $vehicle) {
            $status = $vehicle->getAttribute('document_status');

            return ($status['blocked'] ?? false) || ($status['alert'] ?? false)
                || collect($status['items'] ?? [])->contains(fn (array $item) => $item['state'] === 'missing');
        })->values();

        $owners = User::query()
            ->where('security_company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'username']);

        return view('modules.company.supervision.vehicles', [
            'vehicles' => $vehicles,
            'alerts' => $alerts,
            'owners' => $owners,
            'ownerTypes' => SupervisorFleetOwnerType::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('company.supervision.view'), 403);
        $companyId = app(ActingCompanyResolver::class)->requireId($request->user());
        $data = $this->validated($request, true);

        $this->vehicles->create($request->user(), $companyId, $data, $this->evidence($request));

        return redirect()->route('company.supervision.vehicles.index')->with('success', 'Vehículo registrado.');
    }

    public function update(Request $request, SupervisorFleetVehicle $vehicle): RedirectResponse
    {
        abort_unless($this->access->adminCanManage($request->user(), $vehicle), 403);
        $data = $this->validated($request, false);
        $this->vehicles->update($vehicle, $data, $request->user(), $this->evidence($request));

        return redirect()->route('company.supervision.vehicles.index')->with('success', 'Vehículo actualizado.');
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
        abort_unless($this->access->adminCanManage($request->user(), $vehicle), 403);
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

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $rules = [
            'plate' => [$creating ? 'required' : 'sometimes', 'string', 'max:12'],
            'brand' => [$creating ? 'required' : 'sometimes', 'string', 'max:80'],
            'line' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:40'],
            'type' => ['nullable', 'string', 'max:40'],
            'soat_expires_at' => ['nullable', 'date'],
            'technical_review_expires_at' => ['nullable', 'date'],
            'soat_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
            'technical_review_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
        ];
        if ($creating) {
            $rules['owner_type'] = ['required', 'in:company,user'];
            $rules['owner_id'] = ['nullable', 'integer'];
        }

        return Arr::except($request->validate($rules), ['soat_pdf', 'technical_review_pdf']);
    }
}
