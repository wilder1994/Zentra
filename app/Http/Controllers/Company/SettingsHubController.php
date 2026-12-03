<?php

declare(strict_types=1);

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Services\Company\BuildSettingsPanelService;
use App\Support\Company\SettingsCatalog;
use App\Support\Platform\ActingCompanyResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use InvalidArgumentException;

final class SettingsHubController extends Controller
{
    public function __construct(
        private readonly BuildSettingsPanelService $panels,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        abort_unless(
            $request->user()?->can('company.settings.view')
            || $request->user()?->can('company.settings.manage')
            || $request->user()?->hasRole('super-admin'),
            403
        );

        $groups = SettingsCatalog::groups();
        $openGroup = (string) $request->query('group', '');
        $openCatalog = (string) $request->query('catalog', '');

        if ($openCatalog !== '' && SettingsCatalog::find($openCatalog) === null) {
            $openCatalog = '';
        }
        if ($openGroup !== '' && ! isset($groups[$openGroup])) {
            $openGroup = SettingsCatalog::groupOf($openCatalog) ?? '';
        }
        if ($openCatalog !== '' && $openGroup === '') {
            $openGroup = (string) SettingsCatalog::groupOf($openCatalog);
        }

        if ($openCatalog === 'integraciones') {
            return redirect()->route('company.settings.integrations.index');
        }
        if ($openCatalog === 'riesgo-observatorio') {
            return redirect()->route('company.settings.risk.index', array_filter(
                $request->only(['seccion', 'eje', 'year', 'q', 'installation_id', 'observatory_report_type_id', 'cell_band', 'folio', 'from', 'to', 'client_id']),
                fn (mixed $value): bool => $value !== null && $value !== '',
            ));
        }

        return view('modules.company.settings.hub', [
            'groups' => $groups,
            'openGroup' => $openGroup,
            'openCatalog' => $openCatalog,
            'panelUrl' => route('company.settings.hub.panel', ['catalog' => '__KEY__']),
        ]);
    }

    public function panel(Request $request, string $catalog): Response|View
    {
        abort_unless(
            $request->user()?->can('company.settings.view')
            || $request->user()?->can('company.settings.manage')
            || $request->user()?->hasRole('super-admin'),
            403
        );

        $companyId = app(ActingCompanyResolver::class)->requireId($request->user());

        try {
            $panel = $this->panels->execute($catalog, $companyId, $request->user());
        } catch (InvalidArgumentException) {
            abort(404);
        }

        return response()
            ->view($panel['view'], $panel['data'])
            ->header('Cache-Control', 'no-store');
    }

    public function risk(Request $request): View
    {
        abort_unless(
            $request->user()?->can('company.settings.view')
            || $request->user()?->can('company.settings.manage')
            || $request->user()?->hasRole('super-admin'),
            403,
        );

        $companyId = app(ActingCompanyResolver::class)->requireId($request->user());

        return view('modules.company.settings.risk', array_merge(
            app(ObservatoryEventController::class)->riskScreen($request, $companyId),
            ['canManage' => $request->user()?->can('company.settings.manage') || $request->user()?->hasRole('super-admin')],
        ));
    }
}
