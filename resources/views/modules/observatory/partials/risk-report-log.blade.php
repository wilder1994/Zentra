@php
    $control = 'h-9 rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white';
    $q = (string) request('q', '');
    $clearUrl = \App\Support\Company\SettingsCatalog::observatoryRisk(['seccion' => 'log']);
@endphp
<div
    x-data="{
        filters: false,
        q: @js($q),
        installationId: @js((string) request('installation_id', '')),
        typeId: @js((string) request('observatory_report_type_id', '')),
        cellBand: @js((string) request('cell_band', '')),
        folio: @js((string) request('folio', '')),
        from: @js((string) request('from', '')),
        to: @js((string) request('to', '')),
        timer: null,
        inflight: null,
        listUrl: @js(route('company.observatory.types.index')),
        pageUrl: @js(\App\Support\Company\SettingsCatalog::observatoryRisk()),
        params() {
            const params = new URLSearchParams();
            params.set('seccion', 'log');
            if (this.q.trim() !== '') params.set('q', this.q.trim());
            if (this.installationId !== '') params.set('installation_id', this.installationId);
            if (this.typeId !== '') params.set('observatory_report_type_id', this.typeId);
            if (this.cellBand !== '') params.set('cell_band', this.cellBand);
            if (this.folio !== '') params.set('folio', this.folio);
            if (this.from !== '') params.set('from', this.from);
            if (this.to !== '') params.set('to', this.to);
            return params;
        },
        queue() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.search(), 180);
        },
        async search() {
            const shown = this.params();
            const fetchParams = new URLSearchParams(shown);
            fetchParams.set('fragment', '1');
            if (this.inflight) this.inflight.abort();
            this.inflight = new AbortController();
            try {
                const response = await fetch(this.listUrl + '?' + fetchParams.toString(), {
                    signal: this.inflight.signal,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!response.ok) return;
                this.$refs.results.innerHTML = await response.text();
                history.replaceState(null, '', this.pageUrl + '&' + shown.toString());
            } catch (error) {
                if (error.name !== 'AbortError') return;
            }
        },
        apply() {
            this.filters = false;
            this.search();
        },
        clear() {
            this.q = '';
            this.installationId = '';
            this.typeId = '';
            this.cellBand = '';
            this.folio = '';
            this.from = '';
            this.to = '';
            this.filters = false;
            this.search();
        },
    }"
>
    <div class="mb-3 flex flex-wrap items-center gap-2">
        <input type="search" name="q" x-model="q" @input="queue()" @keydown.enter.prevent="search()" placeholder="Reporte, instalación, comuna o tipo" class="{{ $control }} min-w-[16rem] flex-1">
        <button type="button" @click="filters = true" class="{{ $control }}">Filtros</button>
        <a href="{{ $clearUrl }}" class="{{ $control }} inline-flex items-center" @click.prevent="clear()">Limpiar</a>
        <template x-teleport="body">
            <div x-show="filters" x-cloak class="fixed inset-0 z-[90] flex items-center justify-center p-4" role="dialog" aria-modal="true" @keydown.escape.window="filters = false">
                <div class="absolute inset-0 bg-slate-950/80" @click="filters = false"></div>
                <div class="relative w-full max-w-lg rounded-xl border border-slate-700 bg-slate-900 p-5 shadow-xl">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <h3 class="text-sm font-semibold text-white">Filtros del log</h3>
                        <button type="button" class="text-xs text-slate-400 hover:text-white" @click="filters = false">Cerrar</button>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block text-[11px] text-slate-500">Instalación
                            <select x-model="installationId" class="{{ $control }} mt-1 w-full">
                                <option value="">Todas</option>
                                @foreach ($logSites ?? [] as $site)
                                    <option value="{{ $site->id }}">{{ $site->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block text-[11px] text-slate-500">Tipo de reporte
                            <select x-model="typeId" class="{{ $control }} mt-1 w-full">
                                <option value="">Todos</option>
                                @foreach ($types ?? [] as $type)
                                    <option value="{{ $type->id }}">{{ $type->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block text-[11px] text-slate-500">Banda del cruce
                            <select x-model="cellBand" class="{{ $control }} mt-1 w-full">
                                <option value="">Todas</option>
                                @foreach (['BAJO' => 'Bajo', 'MEDIO' => 'Medio', 'ALTO' => 'Alto', 'CRITICO' => 'Crítico'] as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block text-[11px] text-slate-500">Folio
                            <select x-model="folio" class="{{ $control }} mt-1 w-full">
                                <option value="">Todos</option>
                                <option value="abierto">Abierto</option>
                                <option value="cerrado">Cerrado</option>
                            </select>
                        </label>
                        <label class="block text-[11px] text-slate-500">Desde
                            <input type="date" x-model="from" class="{{ $control }} mt-1 w-full">
                        </label>
                        <label class="block text-[11px] text-slate-500">Hasta
                            <input type="date" x-model="to" class="{{ $control }} mt-1 w-full">
                        </label>
                    </div>
                    <button type="button" class="{{ $control }} mt-4" @click="apply()">Aplicar</button>
                </div>
            </div>
        </template>
    </div>
    <div x-ref="results">
        @include('modules.observatory.partials.risk-report-log-results')
    </div>
</div>
