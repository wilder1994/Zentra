<?php

declare(strict_types=1);

namespace App\Http\Controllers\Wcodex;

use App\Domain\Geo\GeoAddressData;
use App\Http\Controllers\Controller;
use App\Models\SecurityCompany;
use App\Services\Platform\ReactivateCompanyService;
use App\Services\Platform\SuspendCompanyService;
use App\Services\Tenant\CreateCompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class InternalCompanyController extends Controller
{
    public function store(Request $request, CreateCompanyService $create): JsonResponse
    {
        $this->assertSigned($request);
        $validated = $request->validate([
            'legal_name' => ['required', 'string', 'max:160'],
            'trade_name' => ['required', 'string', 'max:160'],
            'tax_id' => ['required', 'string', 'max:40'],
            'party_type' => ['required', 'in:legal_entity,natural_person'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'billing_cycle' => ['required', 'in:monthly,annual'],
            'manual_seats' => ['nullable', 'integer', 'min:0'],
            'hardware_seats' => ['nullable', 'integer', 'min:0'],
            'supervision_seats' => ['nullable', 'integer', 'min:0'],
            'indexing_seats' => ['nullable', 'integer', 'min:0'],
            'observatory_seats' => ['nullable', 'integer', 'min:0'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'department' => ['required', 'string', 'max:120'],
        ]);

        try {
            $company = $create->execute($validated, GeoAddressData::fromValidated($validated));
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'error' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json(['ok' => true, 'company_id' => $company->id]);
    }

    public function cut(Request $request, SuspendCompanyService $suspend): JsonResponse
    {
        $this->assertSigned($request);
        $company = SecurityCompany::query()->findOrFail((int) $request->input('company_id'));
        $suspend->execute($company, null, 'Corte inmediato de servicio');

        return response()->json(['ok' => true]);
    }

    public function reactivate(Request $request, ReactivateCompanyService $reactivate): JsonResponse
    {
        $this->assertSigned($request);
        $company = SecurityCompany::query()->findOrFail((int) $request->input('company_id'));
        $reactivate->execute($company);

        return response()->json(['ok' => true]);
    }

    private function assertSigned(Request $request): void
    {
        $secret = (string) config('wcodex.sync_secret');
        $timestamp = (string) $request->header('X-Wcodex-Timestamp', '');
        $signature = (string) $request->header('X-Wcodex-Signature', '');
        $body = $request->getContent();
        abort_if($secret === '' || $timestamp === '' || abs(time() - (int) $timestamp) > 120, 401);
        abort_unless(hash_equals(hash_hmac('sha256', $timestamp.'.'.$body, $secret), $signature), 401);
    }
}
