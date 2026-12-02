<div class="overflow-visible rounded-lg border border-slate-800">
    <table class="min-w-full text-sm">
        <thead class="bg-slate-900/80 text-slate-400 text-xs uppercase">
            <tr>
                <th class="px-4 py-3 text-left">Identificación</th>
                <th class="px-4 py-3 text-left">Nombre</th>
                <th class="px-4 py-3 text-left">Estado</th>
                <th class="px-4 py-3 text-left">Cargo</th>
                <th class="px-4 py-3 text-left">Ingreso</th>
                <th class="px-4 py-3 text-left">Teléfono</th>
                <th class="px-4 py-3 text-left">Asignación</th>
                <th class="px-4 py-3 text-right">Acciones</th>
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
                            <span class="text-xs text-slate-500">Archivado</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-slate-400">{{ $employee->jobTitle?->name ?? '—' }}</td>
                    <td class="px-4 py-3 text-slate-400">{{ $employee->hired_on?->format('d/m/Y') ?? '—' }}</td>
                    <td class="px-4 py-3 text-slate-400">{{ $employee->phone ?: '—' }}</td>
                    <td class="px-4 py-3">
                        @php
                            $post = $employee->supervisorPosts->first();
                        @endphp
                        @if ($post)
                            <span class="block text-[11px] font-normal leading-4 text-slate-300">{{ $post->installation?->name ?: '—' }}</span>
                            <span class="block text-[11px] font-normal leading-4 text-slate-500">{{ $post->name }}</span>
                        @else
                            <span class="block text-[11px] font-normal leading-4 text-slate-400">{{ $employee->securityCompany?->displayName() ?: '—' }}</span>
                        @endif
                    </td>
                    <td class="relative px-4 py-3 text-right" x-data="{ menu: false }" @click.outside="menu = false">
                        <button type="button" class="inline-flex h-7 items-center rounded-full border border-slate-700 px-3 text-[11px] font-semibold text-slate-200 hover:bg-slate-800" @click="menu = !menu">Acciones</button>
                        <div x-show="menu" x-cloak class="absolute z-30 mt-1 w-36 rounded-lg border border-slate-700 bg-slate-900 py-1 text-left shadow-xl">
                            <a href="{{ route('company.employees.show', $employee) }}" class="block px-3 py-1.5 text-xs text-slate-200 hover:bg-slate-800">Ficha</a>
                            @if ($employee->is_active)
                                <a href="{{ route('company.employees.edit', $employee) }}" class="block px-3 py-1.5 text-xs text-slate-200 hover:bg-slate-800">Editar</a>
                            @endif
                            <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-slate-200 hover:bg-slate-800" @click="menu = false; $dispatch('employee-history', { url: @js(route('company.employees.history', $employee)), name: @js($employee->fullName()) })">Historial</button>
                            @if ($employee->is_active)
                                <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-rose-300 hover:bg-slate-800" @click="menu = false; $dispatch('employee-lifecycle', { url: @js(route('company.employees.archive', $employee)), mode: 'archive', assigned: @js($post !== null), name: @js($employee->fullName()) })">Archivar</button>
                            @else
                                <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-emerald-300 hover:bg-slate-800" @click="menu = false; $dispatch('employee-lifecycle', { url: @js(route('company.employees.restore', $employee)), mode: 'restore', assigned: false, name: @js($employee->fullName()) })">Desarchivar</button>
                            @endif
                        </div>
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
