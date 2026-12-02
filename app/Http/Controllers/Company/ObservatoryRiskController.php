<?php

declare(strict_types=1);

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\InstallationRiskAlert;
use App\Models\ObservatoryEvent;
use App\Models\RiskModelParameter;
use App\Services\Observatory\BuildInstallationRiskService;
use App\Services\Observatory\RecordRiskModelAudit;
use App\Support\Observatory\RiskCache;
use App\Support\Platform\ActingCompanyResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Parámetros amigables del motor de riesgo. Beta y lambda se calculan. */
final class ObservatoryRiskController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', ObservatoryEvent::class);
        abort_unless($request->user()?->can('observatory.events.update'), 403);

        $data = $request->validate([
            'alpha_percent' => ['required', 'integer', 'between:0,100'],
            'gamma_percent' => ['required', 'integer', 'between:0,100'],
            'half_life_days' => ['required', 'integer', 'between:1,3650'],
            'report_points_for_full' => ['required', 'integer', 'between:1,10000'],
            'threshold_low' => ['required', 'integer', 'between:0,100'],
            'threshold_medium' => ['required', 'integer', 'between:0,100'],
            'threshold_high' => ['required', 'integer', 'between:0,100'],
            'threshold_critical' => ['required', 'integer', 'between:0,100'],
            'color_low' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'color_medium' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'color_high' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'color_critical' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'closed_report_percent' => ['required', 'integer', 'between:0,100'],
            'last_reviewed_on' => ['nullable', 'date'],
            'next_review_on' => ['nullable', 'date'],
            'treatment_inferior' => ['required', 'string', 'max:500'],
            'treatment_low' => ['required', 'string', 'max:500'],
            'treatment_medium' => ['required', 'string', 'max:500'],
            'treatment_high' => ['required', 'string', 'max:500'],
            'treatment_critical' => ['required', 'string', 'max:500'],
            'alerts_enabled' => ['required', 'boolean'],
        ]);

        $request->validate([
            'threshold_medium' => [
                function (string $attribute, mixed $value, \Closure $fail) use ($data): void {
                    if ((int) $data['threshold_low'] > (int) $data['threshold_medium']
                        || (int) $data['threshold_medium'] > (int) $data['threshold_high']
                        || (int) $data['threshold_high'] > (int) $data['threshold_critical']) {
                        $fail('Los umbrales van de menor a mayor: bajo, medio, alto y crítico.');
                    }
                },
            ],
        ]);

        $companyId = app(ActingCompanyResolver::class)->requireId($request->user());
        $percent = (int) $data['closed_report_percent'];
        unset($data['closed_report_percent']);
        $data['closed_report_factor'] = round($percent / 100, 2);
        $data['last_reviewed_on'] = ($data['last_reviewed_on'] ?? null) ?: null;
        $data['next_review_on'] = ($data['next_review_on'] ?? null) ?: null;

        $parameters = RiskModelParameter::forCompany($companyId);
        $before = $parameters->auditState();
        $parameters->update($data);
        $parameters->refresh();
        app(RecordRiskModelAudit::class)->write($companyId, 'parameters', 'parameters', $before, $parameters->auditState());
        RiskCache::bump($companyId);
        app(BuildInstallationRiskService::class)->execute($companyId, null, null, 'parametros');

        return back()->with('success', 'Parámetros del riesgo guardados.');
    }

    public function acknowledge(Request $request, InstallationRiskAlert $alert): RedirectResponse
    {
        $this->authorize('viewAny', ObservatoryEvent::class);
        abort_unless($request->user()?->can('observatory.events.update'), 403);
        $companyId = app(ActingCompanyResolver::class)->requireId($request->user());
        abort_unless((int) $alert->security_company_id === $companyId, 404);

        if ($alert->acknowledged_at === null) {
            $alert->update([
                'acknowledged_by' => $request->user()?->id,
                'acknowledged_at' => now(),
            ]);
        }

        return back()->with('success', 'Alerta marcada como revisada.');
    }
}
