<?php

declare(strict_types=1);

namespace App\Http\Controllers\Wcodex;

use App\Http\Controllers\Controller;
use App\Models\IdentityDocumentType;
use App\Services\Platform\ManageIdentityDocumentTypeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InternalCatalogController extends Controller
{
    public function storeDocumentType(Request $request, ManageIdentityDocumentTypeService $types): JsonResponse
    {
        $this->assertSigned($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $type = $types->create([
            'name' => $validated['name'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return response()->json(['ok' => true, 'id' => $type->id, 'code' => $type->code]);
    }

    public function toggleDocumentType(Request $request, ManageIdentityDocumentTypeService $types): JsonResponse
    {
        $this->assertSigned($request);
        $type = IdentityDocumentType::query()->findOrFail((int) $request->input('id'));
        $types->update($type, ['is_active' => ! (bool) $type->is_active]);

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
