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
