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
            perPage: @js((string) $perPage),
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
                },
            }"
        x-on:keydown.escape.window="open = false"
    >
        @php
            $filterCount = ($status !== 'active' ? 1 : 0)
                + ($jobTitleId > 0 ? 1 : 0)
                + (($hiredFrom || $hiredTo) ? 1 : 0)
                + ($eps !== '' ? 1 : 0);
        @endphp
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
            <select class="h-9 min-w-40 rounded-lg border border-slate-700 bg-slate-950 pl-3 pr-8 text-sm text-white" x-model="perPage" x-on:change="go()" aria-label="Resultados por página">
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
                                <option value="active">Activos</option>
                                <option value="archived">Retiro</option>
                                <option value="all">Todos</option>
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
                            <button type="button" class="h-9 rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-500" x-on:click="open = false; go()">Aplicar</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="space-y-4" x-ref="results">
            @include('modules.company.employees.partials.results')
        </div>
    </div>
</x-company-layout>
