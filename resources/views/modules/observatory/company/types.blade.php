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
@endphp
<x-company-layout title="Riesgos del Observatorio">
    <x-slot:headerTabs>
        <div class="flex w-full items-center justify-between gap-3">
            <div class="flex min-w-0 items-center gap-1.5">
                @if ($section === 'comunas')
                    <h2 class="text-sm font-semibold text-white">Delitos por comuna y veredas</h2>
                @elseif ($section === 'catalogo')
                    @include('modules.observatory.partials.nav-tabs', [
                        'indexRoute' => 'company.observatory.events.index',
                        'typesRoute' => 'company.observatory.types.index',
                        'vista' => 'tipos',
                        'riskCatalog' => true,
                        'riskAxis' => $axis,
                    ])
                @else
                    @include('modules.observatory.partials.nav-tabs', [
                        'indexRoute' => 'company.observatory.events.index',
                        'typesRoute' => 'company.observatory.types.index',
                        'vista' => 'tipos',
                    ])
                @endif
            </div>
            <div class="flex shrink-0 items-center gap-2">
                @if ($section !== '')
                    <a href="{{ route('company.observatory.types.index') }}" class="inline-flex h-9 items-center rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white">← Volver</a>
                @endif
                @include('modules.observatory.partials.risk-help', ['guide' => $guide])
                @if ($section === 'comunas' && $canEdit)
                    <button type="submit" form="crime-figures-form" class="h-8 rounded-lg bg-teal-600 px-3 text-xs font-semibold text-white">Guardar</button>
                @endif
            </div>
        </div>
    </x-slot:headerTabs>

    @if ($section === '')
        @include('modules.observatory.partials.risk-hub')
    @else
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
</x-company-layout>
