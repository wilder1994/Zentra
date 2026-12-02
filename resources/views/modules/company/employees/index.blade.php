<x-company-layout title="Empleados">
    <x-slot:actions>
        <x-ui.button variant="secondary" :href="route('company.employees.export')" size="sm" title="Empleados activos en el formato de carga (sirve para Arzen)">Exportar</x-ui.button>
        <x-ui.button variant="secondary" :href="route('company.employees.template')" size="sm">Formato</x-ui.button>
        <button
            type="button"
            class="inline-flex h-9 items-center justify-center rounded-lg border border-slate-700 px-4 text-sm font-medium text-slate-200 hover:bg-slate-800"
            onclick="window.dispatchEvent(new CustomEvent('open-employee-import'))"
        >
            Carga masiva
        </button>
        <x-ui.button :href="route('company.employees.create')" size="sm">Nuevo empleado</x-ui.button>
    </x-slot:actions>

    <div
        class="space-y-4"
        x-data="{
            open: false,
            q: @js($search),
            status: @js($status),
            jobTitleId: @js((string) $jobTitleId),
            hiredFrom: @js($hiredFrom ?? ''),
            hiredTo: @js($hiredTo ?? ''),
            eps: @js($eps),
            typeId: @js((string) $typeId),
            assignment: @js($assignment),
            perPage: @js((string) $perPage),
            lifeOpen: false,
            lifeUrl: '',
            lifeMode: 'archive',
            lifeAssigned: false,
            lifeName: '',
            historyOpen: false,
            historyLoading: false,
            historyHtml: '',
            historyError: '',
            timer: null,
            inflight: null,
            listUrl: @js(route('company.employees.index')),
            params() {
                const params = new URLSearchParams();
                if (this.q.trim() !== '') params.set('q', this.q.trim());
                if (this.status !== 'active') params.set('status', this.status);
                if (this.jobTitleId !== '' && this.jobTitleId !== '0') params.set('job_title_id', this.jobTitleId);
                if (this.hiredFrom !== '') params.set('hired_from', this.hiredFrom);
                if (this.hiredTo !== '') params.set('hired_to', this.hiredTo);
                if (this.eps !== '') params.set('eps', this.eps);
                if (this.typeId !== '' && this.typeId !== '0') params.set('type', this.typeId);
                if (this.assignment !== '') params.set('assignment', this.assignment);
                if (this.perPage !== '25') params.set('per_page', this.perPage);
                return params;
            },
            go() {
                const query = this.params().toString();
                window.location = this.listUrl + (query ? '?' + query : '');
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
                    if (window.Alpine?.initTree) window.Alpine.initTree(this.$refs.results);
                    const query = shown.toString();
                    history.replaceState(null, '', this.listUrl + (query ? '?' + query : ''));
                } catch (error) {
                    if (error.name !== 'AbortError') return;
                }
            },
            clearFilters() {
                    this.status = 'active';
                    this.jobTitleId = '0';
                    this.hiredFrom = '';
                    this.hiredTo = '';
                    this.eps = '';
                    this.typeId = '0';
                    this.assignment = '';
                    this.open = false;
                    this.search();
                },
            pick(status, type, assignment) {
                this.status = status;
                this.typeId = String(type);
                this.assignment = assignment;
                this.search();
            },
            openLife(detail) {
                this.lifeUrl = detail.url;
                this.lifeMode = detail.mode;
                this.lifeAssigned = !!detail.assigned;
                this.lifeName = detail.name;
                this.lifeOpen = true;
            },
            async openHistory(detail) {
                this.historyOpen = true;
                this.historyLoading = true;
                this.historyError = '';
                this.historyHtml = '';
                try {
                    const res = await fetch(detail.url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    if (! res.ok) throw new Error('No se pudo cargar el historial.');
                    this.historyHtml = await res.text();
                } catch (e) {
                    this.historyError = e?.message || 'Error al cargar.';
                } finally {
                    this.historyLoading = false;
                }
            },
            }"
        x-on:keydown.escape.window="open = false; lifeOpen = false; historyOpen = false"
        x-on:employee-lifecycle.window="openLife($event.detail)"
        x-on:employee-history.window="openHistory($event.detail)"
    >
        @php
            $filterCount = ($status !== 'active' ? 1 : 0)
                + ($jobTitleId > 0 ? 1 : 0)
                + (($hiredFrom || $hiredTo) ? 1 : 0)
                + ($eps !== '' ? 1 : 0)
                + ($typeId > 0 ? 1 : 0)
                + ($assignment !== '' ? 1 : 0);
            $kpiOn = fn (string $kpiStatus, string $kpiType = '0', string $kpiAssignment = '') => $status === $kpiStatus && (string) $typeId === $kpiType && $assignment === $kpiAssignment;
        @endphp
        <div class="flex flex-wrap gap-2">
            <button type="button" class="min-w-28 flex-1 rounded-lg border px-2.5 py-2 text-left {{ $kpiOn('all') ? 'border-slate-500 bg-slate-900 ring-1 ring-indigo-400/80' : 'border-slate-700 bg-slate-900' }}" @click="pick('all', '0', '')">
                <p class="text-[11px] leading-4 text-slate-400">Trabajadores</p>
                <p class="text-sm font-semibold tabular-nums text-white">{{ $summary['total'] }}</p>
            </button>
            <button type="button" class="min-w-28 flex-1 rounded-lg border px-2.5 py-2 text-left {{ $kpiOn('active') ? 'border-emerald-700 bg-emerald-950/30 ring-1 ring-indigo-400/80' : 'border-emerald-900/80 bg-emerald-950/20' }}" @click="pick('active', '0', '')">
                <p class="text-[11px] leading-4 text-slate-400">Activos</p>
                <p class="text-sm font-semibold tabular-nums text-emerald-200">{{ $summary['active'] }}</p>
            </button>
            <button type="button" class="min-w-28 flex-1 rounded-lg border px-2.5 py-2 text-left {{ $kpiOn('archived') ? 'border-slate-500 bg-slate-900 ring-1 ring-indigo-400/80' : 'border-slate-700 bg-slate-950/40' }}" @click="pick('archived', '0', '')">
                <p class="text-[11px] leading-4 text-slate-400">Archivados</p>
                <p class="text-sm font-semibold tabular-nums text-slate-200">{{ $summary['archived'] }}</p>
            </button>
            @foreach ($summary['types'] as $type)
                <button type="button" class="min-w-28 flex-1 rounded-lg border px-2.5 py-2 text-left {{ $kpiOn('all', (string) $type['id']) ? 'border-sky-700 bg-sky-950/30 ring-1 ring-indigo-400/80' : 'border-sky-900/80 bg-sky-950/20' }}" @click="pick('all', '{{ $type['id'] }}', '')">
                    <p class="truncate text-[11px] leading-4 text-slate-400">{{ $type['name'] }}</p>
                    <p class="text-sm font-semibold tabular-nums text-sky-100">{{ $type['count'] }}</p>
                </button>
            @endforeach
            <button type="button" class="min-w-28 flex-1 rounded-lg border px-2.5 py-2 text-left {{ $kpiOn('all', '0', 'posted') ? 'border-indigo-700 bg-indigo-950/30 ring-1 ring-indigo-400/80' : 'border-indigo-900/80 bg-indigo-950/20' }}" @click="pick('all', '0', 'posted')">
                <p class="text-[11px] leading-4 text-slate-400">En puesto</p>
                <p class="text-sm font-semibold tabular-nums text-indigo-100">{{ $summary['posted'] }}</p>
            </button>
            <button type="button" class="min-w-28 flex-1 rounded-lg border px-2.5 py-2 text-left {{ $kpiOn('all', '0', 'unposted') ? 'border-amber-700 bg-amber-950/30 ring-1 ring-indigo-400/80' : 'border-amber-900/80 bg-amber-950/20' }}" @click="pick('all', '0', 'unposted')">
                <p class="text-[11px] leading-4 text-slate-400">Sin puesto</p>
                <p class="text-sm font-semibold tabular-nums text-amber-100">{{ $summary['unposted'] }}</p>
            </button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <div class="min-w-[16rem] flex-1">
                <x-ui.input
                    name="q"
                    x-model="q"
                    x-on:input="queue()"
                    placeholder="Buscar por cualquier dato de la fila"
                    autocomplete="off"
                />
            </div>
            <button
                type="button"
                class="inline-flex h-9 items-center gap-2 rounded-lg border border-slate-700 px-3 text-sm text-slate-200 hover:bg-slate-800"
                x-on:click="open = true"
            >
                Filtros
                @if ($filterCount > 0)
                    <span class="rounded-full bg-indigo-600 px-1.5 text-[11px] font-semibold text-white">{{ $filterCount }}</span>
                @endif
            </button>
            <select class="h-9 min-w-40 rounded-lg border border-slate-700 bg-slate-950 pl-3 pr-8 text-sm text-white" x-model="perPage" x-on:change="search()" aria-label="Resultados por página">
                @foreach ([10, 25, 50, 100] as $size)
                    <option value="{{ $size }}">Resultado: {{ $size }}</option>
                @endforeach
            </select>

            <div x-show="open" x-cloak class="fixed inset-0 z-[80]" style="display: none;">
                <div class="absolute inset-0 bg-black/70" x-on:click="open = false"></div>
                <div class="relative mx-auto mt-16 w-full max-w-lg rounded-2xl border border-slate-800 bg-slate-900 shadow-2xl">
                    <div class="flex items-center justify-between border-b border-slate-800 px-5 py-4">
                        <p class="text-sm font-semibold text-white">Filtros</p>
                        <button type="button" class="text-slate-400 hover:text-white" x-on:click="open = false">✕</button>
                    </div>
                    <div class="space-y-4 p-5">
                        <label class="block space-y-1">
                            <span class="text-xs text-slate-400">Estado</span>
                            <select x-model="status" class="h-9 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white">
                                <option value="all" hidden>Todos</option>
                                <option value="active">Activo</option>
                                <option value="archived">Archivado</option>
                            </select>
                        </label>
                        <label class="block space-y-1">
                            <span class="text-xs text-slate-400">Cargo</span>
                            <select x-model="jobTitleId" class="h-9 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white">
                                <option value="0">Todos</option>
                                @foreach ($jobTitles as $title)
                                    <option value="{{ $title->id }}">{{ $title->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="block space-y-1">
                                <span class="text-xs text-slate-400">Ingreso desde</span>
                                <input type="date" x-model="hiredFrom" class="h-9 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white">
                            </label>
                            <label class="block space-y-1">
                                <span class="text-xs text-slate-400">Ingreso hasta</span>
                                <input type="date" x-model="hiredTo" class="h-9 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white">
                            </label>
                        </div>
                        <label class="block space-y-1">
                            <span class="text-xs text-slate-400">EPS</span>
                            <select x-model="eps" class="h-9 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white">
                                <option value="">Todas</option>
                                @foreach ($epsOptions as $name)
                                    <option value="{{ $name }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="flex justify-end gap-2 pt-1">
                            <button type="button" class="h-9 rounded-lg px-3 text-sm text-slate-300 hover:bg-slate-800" x-on:click="clearFilters()">Limpiar</button>
                            <button type="button" class="h-9 rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-500" x-on:click="open = false; search()">Aplicar</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="space-y-4" x-ref="results">
            @include('modules.company.employees.partials.results')
        </div>

        @include('modules.company.employees.partials.lifecycle-modal')

        <div x-show="historyOpen" x-cloak class="fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/80 p-4" role="dialog" aria-modal="true">
            <div class="max-h-[85vh] w-full max-w-lg overflow-hidden rounded-xl border border-slate-700 bg-slate-900 shadow-xl" @click.outside="historyOpen = false">
                <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3">
                    <h5 class="text-sm font-semibold text-white">Historial</h5>
                    <button type="button" class="text-xs text-slate-400 hover:text-white" @click="historyOpen = false">Cerrar</button>
                </div>
                <div class="max-h-[70vh] overflow-y-auto p-4">
                    <div x-show="historyLoading" class="py-10 text-center text-sm text-slate-500">Cargando…</div>
                    <div x-show="historyError" class="rounded-lg border border-rose-800/50 bg-rose-950/30 px-3 py-2 text-sm text-rose-200" x-text="historyError"></div>
                    <div x-show="!historyLoading && !historyError" x-html="historyHtml"></div>
                </div>
            </div>
        </div>
    </div>
</x-company-layout>
