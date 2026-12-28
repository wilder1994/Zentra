<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\SupervisorFleetDocumentKind;
use App\Http\Controllers\Controller;
use App\Models\SupervisorFleetVehicle;
use App\Services\Company\SaveSupervisorFleetVehicleService;
use App\Services\Company\SupervisorFleetVehicleAccess;
use App\Support\Supervision\SupervisorFleetDocumentStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class SupervisorFleetVehicleController extends Controller
{
    public function __construct(
        private readonly SupervisorFleetVehicleAccess $access,
        private readonly SaveSupervisorFleetVehicleService $vehicles,
    ) {}

    public function update(Request $request, SupervisorFleetVehicle $vehicle): JsonResponse
    {
        abort_unless($this->access->supervisorCanEdit($request->user(), $vehicle), 403, 'No puede editar este vehículo.');

        $data = $request->validate([
            'plate' => ['sometimes', 'string', 'max:12'],
            'brand' => ['sometimes', 'string', 'max:80'],
            'line' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:40'],
            'soat_expires_at' => ['nullable', 'date'],
            'technical_review_expires_at' => ['nullable', 'date'],
        ]);

        $vehicle = $this->vehicles->update($vehicle, $data);

        return response()->json([
            'vehicle' => $this->payload($vehicle),
        ]);
    }

    public function storeDocument(Request $request, SupervisorFleetVehicle $vehicle): JsonResponse
    {
        abort_unless($this->access->supervisorCanEdit($request->user(), $vehicle), 403, 'No puede editar este vehículo.');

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

        return response()->json([
            'vehicle' => $this->payload($vehicle->fresh(['documents'])),
        ]);
    }

    public function showDocument(Request $request, SupervisorFleetVehicle $vehicle, string $kind): BinaryFileResponse
    {
        abort_unless($this->access->supervisorCanUse($request->user(), $vehicle), 403);
        $documentKind = SupervisorFleetDocumentKind::tryFrom($kind);
        abort_if($documentKind === null, 404);

        $document = $vehicle->documents()->where('kind', $documentKind)->first();
        abort_if($document === null || ! is_string($document->pdf_path) || ! Storage::disk('local')->exists($document->pdf_path), 404);

        return response()->file(Storage::disk('local')->path($document->pdf_path), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, max-age=60',
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(SupervisorFleetVehicle $vehicle): array
    {
        $vehicle->loadMissing('documents');
        $docs = $vehicle->documents->keyBy(fn ($doc) => $doc->kind->value);

        return [
            'id' => $vehicle->id,
            'plate' => $vehicle->plate,
            'label' => $vehicle->displayName(),
            'owner_type' => $vehicle->owner_type->value,
            'soat_expires_at' => $vehicle->soat_expires_at?->toDateString(),
            'technical_review_expires_at' => $vehicle->technical_review_expires_at?->toDateString(),
            'has_soat_pdf' => filled($docs->get('soat')?->pdf_path),
            'has_technical_review_pdf' => filled($docs->get('technical_review')?->pdf_path),
            'last_km' => $vehicle->last_km,
            'documents' => SupervisorFleetDocumentStatus::forVehicle($vehicle),
        ];
    }
}
