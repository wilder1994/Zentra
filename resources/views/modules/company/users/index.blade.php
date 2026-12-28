<x-company-layout title="Usuarios">
    @push('styles')
        <style>
            .users-grid { overflow: auto; border-radius: 0; }
            .users-grid thead th {
                position: sticky;
                top: 0;
                z-index: 2;
                background: rgb(15 23 42 / .96);
            }
            html[data-theme="light"] .users-grid thead th { background: #f8fafc; }
            .users-grid th,
            .users-grid td {
                padding: .28rem .55rem;
                line-height: 1.2;
                white-space: nowrap;
            }
            .users-grid td { font-size: .75rem; }
            .users-grid tbody td {
                height: 33px;
                vertical-align: middle;
            }
        </style>
    @endpush

    <x-slot:headerTabs>
        <a href="{{ route('company.users.index', ['status' => 'active']) }}"
           @class(['admin-header-tab', 'is-active' => $status === 'active'])>Activos</a>
        <a href="{{ route('company.users.index', ['status' => 'inactive']) }}"
           @class(['admin-header-tab', 'is-active' => $status === 'inactive'])>Desactivados</a>
    </x-slot:headerTabs>

    @php
        $roles = $users
            ->map(fn ($user) => \App\Support\Auth\AssignableRoles::label($user->roles->first()?->name ?? ''))
            ->filter()
            ->unique()
            ->sort()
            ->values();
    @endphp

    <div class="space-y-3" x-data="usersDirectory()" x-init="q = @js($search); init()">
        <div class="flex items-center gap-2">
            <input
                type="search"
                x-model="q"
                @input="apply()"
                @keydown.enter.prevent
                placeholder="Buscar nombre, usuario, rol, cliente…"
                autocomplete="off"
                class="h-9 min-w-[7rem] flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white placeholder:text-slate-500"
            >
            <button
                type="button"
                class="inline-flex h-9 shrink-0 items-center gap-2 rounded-lg border border-slate-700 px-3 text-sm text-slate-200 hover:bg-slate-800"
                @click="showFilters()"
            >
                <span>Filtros</span>
                <span
                    x-show="filterCount > 0"
                    x-cloak
                    class="inline-flex h-5 min-w-[1.25rem] items-center justify-center rounded-full bg-amber-400 px-1.5 text-xs font-semibold text-slate-950"
                    x-text="filterCount"
                ></span>
            </button>
            <x-ui.button :href="route('company.users.create')" size="sm">+ Nuevo usuario</x-ui.button>
        </div>

        <div class="users-grid border border-slate-800" x-ref="grid">
            <table class="min-w-full text-sm">
                <thead class="text-[11px] uppercase text-slate-400">
                    <tr>
                        <th class="text-left">Nombre</th>
                        <th class="text-left">Usuario</th>
                        <th class="text-left">Email</th>
                        <th class="text-left">Rol</th>
                        <th class="text-left">Clientes</th>
                        <th class="text-right"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse ($users as $user)
                        @php
                            $role = \App\Support\Auth\AssignableRoles::label($user->roles->first()?->name ?? '');
                            $clients = $user->clients->pluck('name')->join(', ');
                            $email = $user->corporate_email ?: ($user->email ?: '');
                            $search = implode(' ', array_filter([
                                $user->name,
                                $user->username,
                                $user->email,
                                $user->corporate_email,
                                $user->document_number,
                                $user->job_title,
                                $role,
                                $clients,
                            ]));
                        @endphp
                        <tr
                            class="hover:bg-slate-900/40"
                            data-user-row
                            data-role="{{ $role }}"
                            data-search="{{ $search }}"
                        >
                            <td class="text-white">{{ $user->name }}</td>
                            <td class="font-mono text-slate-300">{{ $user->username }}</td>
                            <td class="text-slate-300">{{ $email !== '' ? $email : '—' }}</td>
                            <td class="text-slate-400">{{ $role }}</td>
                            <td class="text-slate-400">{{ $clients !== '' ? $clients : '—' }}</td>
                            <td class="text-right whitespace-nowrap">
                                <a href="{{ route('company.users.edit', $user) }}" class="text-indigo-400 hover:text-indigo-300">Editar</a>
                                @if ($user->is_active && ! auth()->user()->is($user))
                                    <form method="POST" action="{{ route('company.users.deactivate', $user) }}" class="inline ml-3" onsubmit="return confirm('¿Desactivar este acceso? El historial no se borra.')">
                                        @csrf
                                        <button type="submit" class="text-amber-400 hover:text-amber-300">Desactivar</button>
                                    </form>
                                @elseif (! $user->is_active)
                                    <form method="POST" action="{{ route('company.users.reactivate', $user) }}" class="inline ml-3" onsubmit="return confirm('¿Reactivar este acceso?')">
                                        @csrf
                                        <button type="submit" class="text-emerald-400 hover:text-emerald-300">Reactivar</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">{{ $status === 'inactive' ? 'Sin usuarios desactivados.' : 'Sin usuarios activos.' }}</td></tr>
                    @endforelse
                    @if ($users->isNotEmpty())
                        <tr x-show="total > 0 && visible === 0" x-cloak>
                            <td colspan="6" class="px-4 py-6 text-center text-slate-500">Sin coincidencias.</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>

        <div x-show="filtersOpen" x-cloak class="fixed inset-0 z-[85] flex items-start justify-center p-4 pt-24 sm:items-center sm:pt-4" @keydown.escape.window="filtersOpen = false">
            <div class="absolute inset-0 bg-slate-950/70" @click="filtersOpen = false"></div>
            <div class="relative w-full max-w-[22rem] rounded-xl border border-slate-700 bg-slate-900 p-4 shadow-2xl">
                <p class="text-sm font-semibold text-white">Filtros</p>
                <label class="mt-3 block">
                    <span class="text-xs text-slate-500">Rol</span>
                    <select x-model="draftRole" class="mt-1 block h-9 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white">
                        <option value="">Todos</option>
                        @foreach ($roles as $roleOption)
                            <option value="{{ $roleOption }}">{{ $roleOption }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="h-9 rounded-lg bg-slate-800 px-3 text-xs font-semibold text-slate-300" @click="clearFilters()">Limpiar</button>
                    <button type="button" class="h-9 rounded-lg bg-indigo-600 px-3 text-xs font-semibold text-white" @click="applyFilters()">Aplicar</button>
                </div>
            </div>
        </div>
    </div>
</x-company-layout>
