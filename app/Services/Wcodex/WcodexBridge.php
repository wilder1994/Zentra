<?php

declare(strict_types=1);

namespace App\Services\Wcodex;

use App\Models\SecurityCompany;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class WcodexBridge
{
    public function syncCompany(SecurityCompany $company): void
    {
        $this->post('/index.php?p=sync-ficha', [
            'company_id' => (int) $company->id,
            'legal_name' => $company->legal_name,
            'trade_name' => $company->trade_name,
            'tax_id' => $company->tax_id,
            'email' => $company->email,
            'phone' => $company->phone,
            'city' => $company->city,
            'address' => $company->address,
            'department' => $company->department,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function requestApi(SecurityCompany $company, array $payload): array
    {
        return $this->post('/index.php?p=api-solicitud', array_merge($payload, [
            'company_id' => (int) $company->id,
            'company_name' => $company->displayName(),
        ]));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload): array
    {
        $secret = (string) config('wcodex.sync_secret');
        $base = (string) config('wcodex.panel_url');
        if ($secret === '' || $base === '') {
            Log::warning('WCodex sync skipped: missing panel URL or secret.');

            return ['ok' => false, 'error' => 'WCodex no está configurado.'];
        }

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '{}';
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'X-Wcodex-Timestamp' => $timestamp,
                    'X-Wcodex-Signature' => $signature,
                    'Accept' => 'application/json',
                ])
                ->withBody($body, 'application/json')
                ->post($base.$path);
        } catch (\Throwable $e) {
            Log::warning('WCodex sync failed.', ['error' => $e->getMessage()]);

            return ['ok' => false, 'error' => 'No se pudo contactar a WCodex.'];
        }

        $decoded = $response->json();
        if (! is_array($decoded)) {
            return [
                'ok' => false,
                'error' => $response->body() !== '' ? $response->body() : 'WCodex no respondió.',
            ];
        }

        $decoded['ok'] = $response->successful() && (($decoded['ok'] ?? true) === true);

        return $decoded;
    }
}
