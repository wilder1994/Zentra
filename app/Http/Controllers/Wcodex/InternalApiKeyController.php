<?php

declare(strict_types=1);

namespace App\Http\Controllers\Wcodex;

use App\Http\Controllers\Controller;
use App\Models\ApiIntegrationKey;
use App\Models\SecurityCompany;
use App\Models\User;
use App\Services\Platform\ManageApiIntegrationKeysService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class InternalApiKeyController extends Controller
{
    public function __construct(
        private readonly ManageApiIntegrationKeysService $keys,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $this->assertSigned($request);
        $company = SecurityCompany::query()->findOrFail((int) $request->input('company_id'));
        $actor = User::query()->where('security_company_id', $company->id)->orderBy('id')->first()
            ?? User::query()->orderBy('id')->firstOrFail();

        try {
            [$key, $plain] = $this->keys->create($company, $actor, [
                'name' => (string) $request->input('name'),
                'user_mode' => (string) $request->input('user_mode', 'new'),
                'user_id' => $request->input('user_id'),
                'new_user_name' => $request->input('new_user_name'),
                'new_user_email' => $request->input('new_user_email'),
                'client_ids' => array_map('intval', (array) $request->input('client_ids', [])),
                'abilities' => array_values((array) $request->input('abilities', [])),
                'expires_at' => $request->filled('expires_at') ? Carbon::parse((string) $request->input('expires_at'))->endOfDay() : null,
            ]);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'error' => collect($e->errors())->flatten()->first()], 422);
        }

        if (Schema::hasColumn('api_integration_keys', 'visible_to_company')) {
            $key->forceFill(['visible_to_company' => false])->save();
        }

        return response()->json([
            'ok' => true,
            'key_id' => $key->id,
            'hint' => $key->token_hint,
            'token' => $plain,
        ]);
    }

    public function reveal(Request $request): JsonResponse
    {
        $this->assertSigned($request);
        $key = ApiIntegrationKey::query()
            ->where('security_company_id', (int) $request->input('company_id'))
            ->whereKey((int) $request->input('key_id'))
            ->firstOrFail();

        $plain = $this->keys->regenerate($key);
        if (Schema::hasColumn('api_integration_keys', 'visible_to_company')) {
            $key->forceFill(['visible_to_company' => true])->save();
        }

        if (Schema::hasTable('api_key_pickups')) {
            DB::table('api_key_pickups')->insert([
                'security_company_id' => $key->security_company_id,
                'api_integration_key_id' => $key->id,
                'wcodex_request_id' => $request->input('request_id'),
                'token_encrypted' => Crypt::encryptString($plain),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return response()->json([
            'ok' => true,
            'hint' => $key->fresh()->token_hint,
            'token' => $plain,
            'key_id' => $key->id,
        ]);
    }

    public function view(Request $request): JsonResponse
    {
        $this->assertSigned($request);
        $key = ApiIntegrationKey::query()
            ->where('security_company_id', (int) $request->input('company_id'))
            ->whereKey((int) $request->input('key_id'))
            ->firstOrFail();

        if ($key->isRevoked()) {
            return response()->json(['ok' => false, 'error' => 'La key está revocada.'], 422);
        }

        $plain = Schema::hasColumn('api_integration_keys', 'token_encrypted')
            ? (string) ($key->token_encrypted ?? '')
            : '';
        if ($plain === '') {
            return response()->json([
                'ok' => false,
                'error' => 'La key completa no quedó guardada. Regenérela para copiarla de nuevo.',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'name' => $key->name,
            'hint' => $key->token_hint,
            'token' => $plain,
        ]);
    }

    public function regenerate(Request $request): JsonResponse
    {
        $this->assertSigned($request);
        $key = ApiIntegrationKey::query()
            ->where('security_company_id', (int) $request->input('company_id'))
            ->whereKey((int) $request->input('key_id'))
            ->firstOrFail();

        try {
            $plain = $this->keys->regenerate($key);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'error' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json([
            'ok' => true,
            'key_id' => $key->id,
            'hint' => $key->fresh()->token_hint,
            'token' => $plain,
            'name' => $key->name,
        ]);
    }

    public function revoke(Request $request): JsonResponse
    {
        $this->assertSigned($request);
        $key = ApiIntegrationKey::query()
            ->where('security_company_id', (int) $request->input('company_id'))
            ->whereKey((int) $request->input('key_id'))
            ->firstOrFail();
        $actor = User::query()->where('security_company_id', $key->security_company_id)->orderBy('id')->first()
            ?? User::query()->orderBy('id')->firstOrFail();
        $this->keys->revoke($key, $actor);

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
