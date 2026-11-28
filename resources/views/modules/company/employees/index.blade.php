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

    <div class="space-y-4">
        @php
            $filterCount = ($status !== 'active' ? 1 : 0)
                + ($jobTitleId > 0 ? 1 : 0)
                + (($hiredFrom || $hiredTo) ? 1 : 0)
                + ($eps !== '' ? 1 : 0);
        @endphp
        <div
            class="flex flex-wrap items-center gap-2"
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
                go() {
                    const params = new URLSearchParams();
                    if (this.q.trim() !== '') params.set('q', this.q.trim());
                    if (this.status !== 'active') params.set('status', this.status);
                    if (this.jobTitleId !== '' && this.jobTitleId !== '0') params.set('job_title_id', this.jobTitleId);
                    if (this.hiredFrom !== '') params.set('hired_from', this.hiredFrom);
                    if (this.hiredTo !== '') params.set('hired_to', this.hiredTo);
                    if (this.eps !== '') params.set('eps', this.eps);
                    if (this.perPage !== '25') params.set('per_page', this.perPage);
                    const query = params.toString();
                    window.location = @js(route('company.employees.index')) + (query ? '?' + query : '');
                },
                queue() {
                    clearTimeout(this.timer);
                    this.timer = setTimeout(() => this.go(), 280);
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

        <div class="rounded-lg border border-slate-800 overflow-hidden">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-900/80 text-slate-400 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Identificación</th>
                        <th class="px-4 py-3 text-left">Nombre</th>
                        <th class="px-4 py-3 text-left">Estado</th>
                        <th class="px-4 py-3 text-left">Cargo</th>
                        <th class="px-4 py-3 text-left">Ingreso</th>
                        <th class="px-4 py-3 text-left">Teléfono</th>
                        <th class="px-4 py-3 text-left">EPS</th>
                        <th class="px-4 py-3 text-right"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse ($employees as $employee)
                        <tr class="hover:bg-slate-900/40">
                            <td class="px-4 py-3 text-slate-300">{{ $employee->document_type }} {{ $employee->document_number }}</td>
                            <td class="px-4 py-3 text-white">{{ $employee->fullName() }}</td>
                            <td class="px-4 py-3">
                                @if ($employee->is_active)
                                    <span class="text-xs text-emerald-300">Activo</span>
                                @else
                                    <span class="text-xs text-slate-500">Retiro</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-400">{{ $employee->jobTitle?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-400">{{ $employee->hired_on?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-400">{{ $employee->phone ?: '—' }}</td>
                            <td class="px-4 py-3 text-slate-400">{{ $employee->eps_name ?: '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('company.employees.show', $employee) }}" class="text-indigo-400 hover:text-indigo-300">Ficha</a>
                                @if ($employee->is_active)
                                    <a href="{{ route('company.employees.edit', $employee) }}" class="ml-3 text-indigo-400 hover:text-indigo-300">Editar</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">Sin empleados en este filtro.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
            <p>
                @if ($employees->total() === 0)
                    0 personas
                @else
                    Mostrando {{ $employees->firstItem() }}–{{ $employees->lastItem() }} de {{ $employees->total() }}
                @endif
            </p>
            <div>{{ $employees->links() }}</div>
        </div>
    </div>
</x-company-layout>
