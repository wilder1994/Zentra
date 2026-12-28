<x-company-layout title="Usuarios">
    <x-slot:headerTabs>
        <a href="{{ route('company.users.index', ['status' => 'active']) }}"
           @class(['admin-header-tab', 'is-active' => $status === 'active'])>Activos</a>
        <a href="{{ route('company.users.index', ['status' => 'inactive']) }}"
           @class(['admin-header-tab', 'is-active' => $status === 'inactive'])>Desactivados</a>
    </x-slot:headerTabs>

    <div class="max-w-5xl space-y-4" x-data="usersDirectory()" x-init="q = @js($search); init()">
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative w-full max-w-md" @click.outside="open = false">
                <input
                    type="search"
                    x-model="q"
                    @input="apply()"
                    @focus="if (q.trim() !== '') open = true"
                    @keydown.arrow-down.prevent="move(1)"
                    @keydown.arrow-up.prevent="move(-1)"
                    @keydown.enter.prevent="enter()"
                    @keydown.escape="open = false"
                    placeholder="Buscar nombre, usuario, rol, cliente…"
                    autocomplete="off"
                    role="combobox"
                    :aria-expanded="open"
                    class="h-9 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white placeholder:text-slate-500"
                >
                <ul
                    x-show="open"
                    x-cloak
                    class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-slate-700 bg-slate-900 py-1 shadow-xl"
                    role="listbox"
                >
                    <template x-for="(row, i) in matches" :key="row.id">
                        <li
                            role="option"
                            :aria-selected="i === active"
                            @mousedown.prevent="pick(row)"
                            @click.prevent="pick(row)"
                            @mouseenter="active = i"
                            :class="i === active ? 'bg-slate-800 text-white' : 'text-slate-300'"
                            class="flex cursor-pointer items-baseline justify-between gap-2 px-3 py-1.5 text-sm"
                        >
                            <span class="truncate" x-text="row.label"></span>
                            <span class="shrink-0 text-[11px] text-slate-500" x-text="row.hint"></span>
                        </li>
                    </template>
                    <li x-show="matches.length === 0" class="px-3 py-1.5 text-sm text-slate-500">Sin coincidencias</li>
                </ul>
            </div>
            <x-ui.button :href="route('company.users.create')" size="sm" class="sm:ml-auto">+ Nuevo usuario</x-ui.button>
        </div>

        <div class="rounded-lg border border-slate-800 overflow-hidden">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-900/80 text-slate-400 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Nombre</th>
                        <th class="px-4 py-3 text-left">Usuario</th>
                        <th class="px-4 py-3 text-left">Email</th>
                        <th class="px-4 py-3 text-left">Rol</th>
                        <th class="px-4 py-3 text-left">Clientes</th>
                        <th class="px-4 py-3 text-right"></th>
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
                            data-id="{{ $user->id }}"
                            data-label="{{ $user->name }}"
                            data-hint="{{ $user->username }}"
                            data-url="{{ route('company.users.edit', $user) }}"
                            data-search="{{ $search }}"
                        >
                            <td class="px-4 py-3 text-white">{{ $user->name }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-300">{{ $user->username }}</td>
                            <td class="px-4 py-3 text-slate-300">{{ $email !== '' ? $email : '—' }}</td>
                            <td class="px-4 py-3 text-slate-400">{{ $role }}</td>
                            <td class="px-4 py-3 text-slate-400 text-xs">{{ $clients !== '' ? $clients : '—' }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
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
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">{{ $status === 'inactive' ? 'Sin usuarios desactivados.' : 'Sin usuarios activos.' }}</td></tr>
                    @endforelse
                    @if ($users->isNotEmpty())
                        <tr x-show="total > 0 && visible === 0" x-cloak>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">Sin coincidencias.</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>
</x-company-layout>
