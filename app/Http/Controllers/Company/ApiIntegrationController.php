<?php

declare(strict_types=1);

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Platform\ApiIntegrationController as PlatformApiIntegrations;
use App\Models\ApiIntegrationKey;
use App\Models\SecurityCompany;
use App\Services\Platform\ManageApiIntegrationKeysService;
use App\Services\Wcodex\WcodexBridge;
use App\Support\Api\ApiAbilities;
use App\Support\Platform\ActingCompanyResolver;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** API keys de la empresa autenticada, dentro de Ajustes. */
final class ApiIntegrationController extends Controller
{
    public function __construct(
        private readonly ManageApiIntegrationKeysService $keys,
        private readonly ActingCompanyResolver $company,
        private readonly WcodexBridge $wcodex,
    ) {}

    public function index(Request $request): View
    {
        abort_unless(
            $request->user()?->can('company.settings.view')
            || $request->user()?->can('company.settings.manage'),
            403,
        );
        $companyId = $this->company->requireId($request->user());
        $canManage = $request->user()->can('company.settings.manage');

        return view('modules.company.settings.integrations', $this->panelData($companyId, $canManage));
    }

    /** @return array<string, mixed> */
    public function panelData(int $companyId, bool $canManage): array
    {
        $company = SecurityCompany::query()->findOrFail($companyId);

        $data = PlatformApiIntegrations::screenData($company, $canManage);
        if (Schema::hasColumn('api_integration_keys', 'visible_to_company')) {
            $data['keys'] = $data['keys']->filter(
                fn (ApiIntegrationKey $key): bool => (bool) ($key->visible_to_company ?? true)
            )->values();
        }

        $plain = null;
        if (Schema::hasTable('api_key_pickups')) {
            $pickup = \Illuminate\Support\Facades\DB::table('api_key_pickups')
                ->where('security_company_id', $companyId)
                ->whereNull('revealed_at')
                ->orderByDesc('id')
                ->first();
            if ($pickup !== null) {
                $plain = [
                    'name' => ApiIntegrationKey::query()->whereKey($pickup->api_integration_key_id)->value('name') ?: 'API',
                    'token' => \Illuminate\Support\Facades\Crypt::decryptString((string) $pickup->token_encrypted),
                ];
                \Illuminate\Support\Facades\DB::table('api_key_pickups')->where('id', $pickup->id)->update([
                    'revealed_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return array_merge($data, [
            'storeUrl' => route('company.settings.integrations.store'),
            'manualUrl' => fn (string $type): string => route('company.settings.integrations.manual', $type),
            'regenerateUrl' => fn (ApiIntegrationKey $key): string => route('company.settings.integrations.regenerate', $key),
            'revokeUrl' => fn (ApiIntegrationKey $key): string => route('company.settings.integrations.revoke', $key),
            'requestMode' => true,
            'pickupPlain' => $plain,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('company.settings.manage'), 403);
        $company = $this->current($request);

        $modules = array_keys(ApiAbilities::modules());
        $levels = [ApiAbilities::LEVEL_NONE, ApiAbilities::LEVEL_READ, ApiAbilities::LEVEL_WRITE, ApiAbilities::LEVEL_CUSTOM];
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'user_mode' => ['required', Rule::in(['existing', 'new'])],
            'user_id' => ['nullable', 'required_if:user_mode,existing', 'integer'],
            'new_user_name' => ['nullable', 'required_if:user_mode,new', 'string', 'max:120'],
            'new_user_email' => ['nullable', 'email', 'max:190'],
            'client_ids' => ['nullable', 'array'],
            'client_ids.*' => ['integer'],
            'levels' => ['required', 'array'],
            'levels.*' => ['string', Rule::in($levels)],
            'custom' => ['nullable', 'array'],
            'custom.*' => ['string', Rule::in(ApiAbilities::all())],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ], [
            'name.required' => 'Ponle un nombre a la key (p. ej. «Secretaría de Educación»).',
            'user_id.required_if' => 'Elige el usuario de la key.',
            'new_user_name.required_if' => 'Escribe el nombre del usuario de integración.',
            'expires_at.after' => 'El vencimiento debe ser una fecha futura.',
        ]);

        $abilities = ApiAbilities::resolve(
            array_intersect_key($validated['levels'], array_flip($modules)),
            $validated['custom'] ?? [],
        );
        if ($abilities === []) {
            return redirect()->route('company.settings.integrations.index')
                ->withInput()
                ->withErrors(['abilities' => 'Elige al menos un permiso para la key.'])
                ->with('integration_modal', 'create');
        }

        $result = $this->wcodex->requestApi($company, [
            'name' => $validated['name'],
            'user_mode' => $validated['user_mode'],
            'user_id' => isset($validated['user_id']) ? (int) $validated['user_id'] : null,
            'new_user_name' => $validated['new_user_name'] ?? null,
            'new_user_email' => $validated['new_user_email'] ?? null,
            'client_ids' => array_map('intval', $validated['client_ids'] ?? []),
            'abilities' => $abilities,
            'expires_at' => isset($validated['expires_at']) ? Carbon::parse($validated['expires_at'])->endOfDay()->toDateTimeString() : null,
            'requested_by_name' => (string) $request->user()?->name,
            'requested_by_email' => (string) $request->user()?->email,
        ]);

        if (empty($result['ok'])) {
            return redirect()->route('company.settings.integrations.index')
                ->withInput()
                ->withErrors(['key' => (string) ($result['error'] ?? 'No se pudo enviar la solicitud a WCodex.')])
                ->with('integration_modal', 'create');
        }

        return redirect()->route('company.settings.integrations.index')
            ->with('success', 'Solicitud enviada a WCodex. La API se crea y se entrega desde el panel general.');
    }

    public function revoke(Request $request, ApiIntegrationKey $key): RedirectResponse
    {
        abort_unless($request->user()?->can('company.settings.manage'), 403);
        $this->owns($request, $key);
        $this->keys->revoke($key, $request->user());

        return redirect()->route('company.settings.integrations.index')
            ->with('success', 'API key revocada. Deja de funcionar de inmediato.');
    }

    public function regenerate(Request $request, ApiIntegrationKey $key): RedirectResponse
    {
        abort_unless($request->user()?->can('company.settings.manage'), 403);
        $this->owns($request, $key);

        try {
            $plain = $this->keys->regenerate($key);
        } catch (ValidationException $e) {
            return redirect()->route('company.settings.integrations.index')->withErrors($e->errors());
        }

        return redirect()->route('company.settings.integrations.index')
            ->with('success', 'API key regenerada. La anterior dejó de funcionar.')
            ->with('api_key_plain', ['name' => $key->name, 'token' => $plain]);
    }

    public function manual(Request $request, string $type): Response
    {
        $titles = PlatformApiIntegrations::MANUALS;
        abort_unless(isset($titles[$type]), 404);
        $company = $this->current($request);

        return Pdf::loadView('modules.admin.companies.manuals.pdf', array_merge(PlatformApiIntegrations::manualData($company), [
            'type' => $type,
            'title' => $titles[$type],
        ]))
            ->setPaper('letter')
            ->setOption('isFontSubsettingEnabled', true)
            ->download(($type === 'integracion' ? 'manual-integracion-api' : 'manual-api-key').'-zentra.pdf');
    }

    private function current(Request $request): SecurityCompany
    {
        return SecurityCompany::query()->findOrFail($this->company->requireId($request->user()));
    }

    private function owns(Request $request, ApiIntegrationKey $key): void
    {
        abort_unless((int) $key->security_company_id === $this->company->requireId($request->user()), 404);
    }
}
