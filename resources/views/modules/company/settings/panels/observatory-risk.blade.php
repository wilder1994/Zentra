@php
    $section = $section ?? '';
    $axis = $axis ?? 'exogeno';
    $guide = match (true) {
        $section === 'motor' => 'motor',
        $section === 'catalogo' && $axis === 'endogeno' => 'reportes',
        $section === 'catalogo' => 'delitos',
        $section === 'comunas' => 'comunas',
        $section === 'log' => 'log',
        default => 'hub',
    };
    $cards = [
        ['seccion' => 'motor', 'title' => 'Umbrales y pesos', 'text' => 'Vida media, semáforo y factor de folio cerrado.'],
        ['seccion' => 'catalogo', 'title' => 'Delitos y reportes', 'text' => 'Matriz 5×5 de la comuna y de la sede.'],
        ['seccion' => 'log', 'title' => 'Log', 'text' => 'Cruce, decaimiento y aporte de cada reporte.'],
        ['seccion' => 'comunas', 'title' => 'Cifras por comuna', 'text' => 'Casos del año, comunas y veredas.'],
    ];
    $heading = [
        'motor' => 'Umbrales y pesos',
        'catalogo' => 'Delitos y reportes',
        'comunas' => 'Cifras por comuna',
        'log' => 'Log de reportes',
    ][$section] ?? '';
    $back = \App\Support\Company\SettingsCatalog::observatoryRisk();
@endphp

@if ($section === '')
    <div class="grid gap-3 sm:grid-cols-2">
        @foreach ($cards as $card)
            <a href="{{ \App\Support\Company\SettingsCatalog::observatoryRisk(['seccion' => $card['seccion']]) }}"
               class="rounded-xl border border-slate-800 bg-slate-950/70 p-4 transition hover:border-indigo-500/50">
                <p class="text-sm font-semibold text-white">{{ $card['title'] }}</p>
                <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ $card['text'] }}</p>
            </a>
        @endforeach
    </div>
@else
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 flex-wrap items-center gap-3">
            <a href="{{ $back }}" class="text-sm text-slate-300 hover:text-white">← Volver</a>
            @if ($section === 'catalogo')
                <a href="{{ \App\Support\Company\SettingsCatalog::observatoryRisk(['seccion' => 'catalogo', 'eje' => 'exogeno']) }}"
                   @class(['admin-header-tab', 'is-active' => $axis === 'exogeno'])>Riesgo exógeno (Comuna)</a>
                <a href="{{ \App\Support\Company\SettingsCatalog::observatoryRisk(['seccion' => 'catalogo', 'eje' => 'endogeno']) }}"
                   @class(['admin-header-tab', 'is-active' => $axis === 'endogeno'])>Riesgo endógeno (Sede)</a>
            @else
                <h2 class="text-sm font-semibold text-white">{{ $heading }}</h2>
            @endif
        </div>
        <div class="flex shrink-0 items-center gap-2">
            @include('modules.observatory.partials.risk-help', ['guide' => $guide])
            @if ($section === 'comunas' && $canEdit)
                <button type="submit" form="crime-figures-form" class="h-8 rounded-lg bg-teal-600 px-3 text-xs font-semibold text-white">Guardar</button>
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="mb-3 rounded-lg border border-rose-500/40 bg-rose-500/10 px-3 py-2 text-sm text-rose-200">
            {{ $errors->first() }}
        </div>
    @endif

    @if ($section === 'motor')
        @include('modules.observatory.partials.risk-parameters', [
            'parameters' => $parameters,
            'canEdit' => $canEdit,
        ])
    @elseif ($section === 'catalogo' && $axis === 'exogeno')
        @include('modules.observatory.partials.risk-crime-catalog', [
            'crimeTypes' => $crimeTypes,
            'parameters' => $parameters,
            'canEdit' => $canEdit,
        ])
    @elseif ($section === 'catalogo')
        @include('modules.observatory.partials.risk-report-catalog', [
            'types' => $types,
            'parameters' => $parameters,
            'canEdit' => $canEdit && $storeClient,
            'nextColor' => $nextColor,
            'storeUrl' => ($canEdit && $storeClient) ? route('company.observatory.types.store', $storeClient) : null,
            'updateRoute' => 'company.observatory.types.update',
            'destroyRoute' => 'company.observatory.types.destroy',
        ])
    @elseif ($section === 'comunas')
        @include('modules.observatory.partials.crime-figures')
    @else
        @include('modules.observatory.partials.risk-report-log', ['reportLog' => $reportLog])
    @endif
@endif
