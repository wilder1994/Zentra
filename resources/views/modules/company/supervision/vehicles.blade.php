<x-company-layout title="Registro de vehículos">
    @push('styles')
        <style>
            .fleet-help-tab {
                position: fixed;
                right: 0;
                top: 50%;
                z-index: 40;
                transform: translateY(-50%);
                display: flex;
                flex-direction: column;
                align-items: center;
                gap: .3rem;
                width: 1.7rem;
                padding: .55rem 0;
                border: 0;
                border-radius: .6rem 0 0 .6rem;
                background: #4f46e5;
                color: #fff;
                box-shadow: -2px 2px 10px rgba(0,0,0,.3);
                font-size: .72rem;
                letter-spacing: .06em;
            }
            .fleet-help-tab span { writing-mode: vertical-rl; transform: rotate(180deg); line-height: 1; }
            html[data-theme="light"] .fleet-help-tab { background: var(--ui-accent); color: var(--ui-accent-ink); }
            .fleet-grid { overflow: auto; border-radius: 0; }
            .fleet-grid thead th {
                position: sticky;
                top: 0;
                z-index: 2;
                background: rgb(15 23 42 / .96);
            }
            html[data-theme="light"] .fleet-grid thead th { background: #f8fafc; }
            .fleet-grid th,
            .fleet-grid td {
                padding: .28rem .55rem;
                line-height: 1.2;
                white-space: nowrap;
            }
            .fleet-grid td { font-size: .75rem; }
            .fleet-grid .fleet-sub { color: #94a3b8; font-weight: 400; }
            html[data-theme="light"] .fleet-grid .fleet-sub { color: #4d675f; }
        </style>
    @endpush

    @php
        $editId = (int) old('_vehicle_id', 0);
        $openCreate = $errors->any() && $editId < 1;
        $openEdit = $errors->any() && $editId > 0;
        $blank = [
            'plate' => old('plate', ''),
            'brand' => old('brand', ''),
            'line' => old('line', ''),
            'model' => old('model', ''),
            'type' => old('type', ''),
            'displacement_cc' => old('displacement_cc', ''),
            'owner_type' => old('owner_type', 'company'),
            'owner_id' => (string) old('owner_id', ''),
            'soat_expires_at' => old('soat_expires_at', ''),
            'technical_review_expires_at' => old('technical_review_expires_at', ''),
        ];
        $boot = [
            'createOpen' => $openCreate,
            'editOpen' => $openEdit,
            'form' => $blank,
            'editUrl' => $openEdit ? route('company.supervision.vehicles.update', $editId) : '',
            'editId' => $editId,
            'owners' => $owners->map(fn ($owner) => [
                'id' => (int) $owner->id,
                'name' => (string) $owner->name,
                'username' => (string) $owner->username,
                'document_number' => (string) ($owner->document_number ?? ''),
            ])->values(),
        ];
        $selectClass = 'mt-1 block h-9 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white';
    @endphp

    <div
        class="space-y-3"
        x-data="fleetRegistry()"
        x-init="boot(@js($boot))"
        x-on:keydown.escape.window="createOpen = false; editOpen = false; historyOpen = false; helpOpen = false; confirmOpen = false; filtersOpen = false; menu = null"
    >
        <div class="flex items-center gap-2">
            @if ($view === 'archived')
            <a href="{{ route('company.supervision.vehicles.index') }}" class="inline-flex h-9 shrink-0 items-center rounded-lg border border-slate-700 px-3 text-sm font-medium text-slate-200 hover:bg-slate-800">Volver</a>
            @else
            <a href="{{ auth()->user()?->can('company.supervision.view') ? route('company.supervision.index') : route('company.dashboard') }}" class="inline-flex h-9 shrink-0 items-center rounded-lg border border-slate-700 px-3 text-sm font-medium text-slate-200 hover:bg-slate-800">Volver</a>
            @endif
            <input
                type="search"
                x-model="q"
                @input="apply()"
                @keydown.enter.prevent
                placeholder="Buscar placa, dueño, fecha, estado…"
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
            <a
                href="{{ route('company.supervision.vehicles.index', ['view' => 'archived']) }}"
                @class([
                    'inline-flex h-9 shrink-0 items-center rounded-lg border px-3 text-sm font-medium',
                    'border-indigo-500 bg-indigo-600/20 text-white' => $view === 'archived',
                    'border-slate-700 text-slate-200 hover:bg-slate-800' => $view !== 'archived',
                ])
            >Archivados</a>
            @if ($canManage && $view !== 'archived')
            <button type="button" class="inline-flex h-9 shrink-0 items-center rounded-lg bg-indigo-600 px-3 text-sm font-semibold text-white hover:bg-indigo-500 sm:px-4" @click="openCreate()">
                <span class="sm:hidden">Alta</span>
                <span class="hidden sm:inline">Alta de vehículo</span>
            </button>
            @endif
        </div>

        @if ($view !== 'archived')
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
            @foreach ([
                ['Total', $kpis['total']],
                ['Carros', $kpis['cars']],
                ['Motos', $kpis['motos']],
                ['Empresa', $kpis['company']],
                ['Usuarios', $kpis['users']],
                ['Documentos vencidos', $kpis['expired']],
            ] as [$label, $value])
                <div class="rounded-xl border border-slate-800 bg-slate-900 px-3 py-2">
                    <p class="text-[11px] uppercase tracking-wide text-slate-500">{{ $label }}</p>
                    <p class="mt-0.5 text-lg font-semibold {{ $label === 'Documentos vencidos' && $value > 0 ? 'text-red-300' : 'text-white' }}">{{ $value }}</p>
                </div>
            @endforeach
        </div>
        @endif

        @if ($errors->any())
            <x-ui.field-error :messages="$errors->all()" />
        @endif

        <div class="fleet-grid border border-slate-800" x-ref="grid">
            <table class="min-w-full text-sm">
                <thead class="text-[11px] uppercase text-slate-400">
                    <tr>
                        <th class="text-left">Placa</th>
                        <th class="text-left">Modelo</th>
                        <th class="text-left">Línea</th>
                        <th class="text-left">Cilindraje</th>
                        <th class="text-left">SOAT</th>
                        <th class="text-left">Tecnomecánica</th>
                        <th class="text-left">Estado</th>
                        <th class="text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse ($vehicles as $vehicle)
                        @php
                            $docs = $vehicle->documents->keyBy(fn ($doc) => $doc->kind->value);
                            $archived = $vehicle->isArchived();
                            $stateKey = \App\Support\Supervision\SupervisorFleetVehicleRegistry::stateKey($vehicle);
                            $filterState = $view === 'archived'
                                ? \App\Support\Supervision\SupervisorFleetVehicleRegistry::filterKey($vehicle)
                                : $stateKey;
                            $stateLabel = \App\Support\Supervision\SupervisorFleetVehicleRegistry::stateLabel($stateKey);
                            $rowClass = match ($stateKey) {
                                'archived' => 'bg-slate-900/40',
                                'inactive' => 'bg-slate-800/50',
                                'expired' => 'bg-red-900/30',
                                'soon', 'missing' => 'bg-amber-900/30',
                                default => 'bg-emerald-900/30',
                            };
                            $soat = $vehicle->soat_expires_at?->format('d/m/Y') ?? 'Sin fecha';
                            $review = $vehicle->technical_review_expires_at?->format('d/m/Y') ?? 'Sin fecha';
                            $hasSoatPdf = filled($docs->get('soat')?->pdf_path);
                            $hasReviewPdf = filled($docs->get('technical_review')?->pdf_path);
                            $payload = [
                                'id' => $vehicle->id,
                                'plate' => $vehicle->plate,
                                'brand' => $vehicle->brand,
                                'line' => $vehicle->line,
                                'model' => $vehicle->model,
                                'type' => $vehicle->typeKey(),
                                'displacement_cc' => $vehicle->displacement_cc,
                                'owner_type' => $vehicle->owner_type?->value ?? 'company',
                                'owner_id' => $vehicle->owner_type === \App\Enums\SupervisorFleetOwnerType::User ? (string) $vehicle->owner_id : '',
                                'soat_expires_at' => $vehicle->soat_expires_at?->toDateString(),
                                'technical_review_expires_at' => $vehicle->technical_review_expires_at?->toDateString(),
                                'update_url' => route('company.supervision.vehicles.update', $vehicle),
                            ];
                            $menu = [
                                'id' => $vehicle->id,
                                'history_url' => route('company.supervision.vehicles.history', $vehicle),
                                'edit' => $payload,
                                'archived' => $archived,
                                'active' => (bool) ($vehicle->is_active ?? true),
                                'has_registry' => (bool) $hasRegistry,
                                'can_manage' => (bool) $canManage,
                                'can_delete' => (bool) $canManage && (int) $vehicle->shifts_count === 0,
                                'deactivate_url' => route('company.supervision.vehicles.deactivate', $vehicle),
                                'activate_url' => route('company.supervision.vehicles.activate', $vehicle),
                                'archive_url' => route('company.supervision.vehicles.archive', $vehicle),
                                'restore_url' => route('company.supervision.vehicles.restore', $vehicle),
                                'destroy_url' => route('company.supervision.vehicles.destroy', $vehicle),
                            ];
                            $search = implode(' ', array_filter([
                                $vehicle->plate,
                                $vehicle->brand,
                                $vehicle->ownerLabel(),
                                $vehicle->typeKey(),
                                $vehicle->model,
                                $vehicle->line,
                                $vehicle->displacement_cc ? $vehicle->displacement_cc.' cc' : null,
                                $soat,
                                $review,
                                $stateLabel,
                                $hasSoatPdf ? 'PDF SOAT' : null,
                                $hasReviewPdf ? 'PDF tecnomecanica' : null,
                            ], fn ($value) => filled($value)));
                        @endphp
                        <tr
                            class="{{ $rowClass }}"
                            data-fleet-row
                            data-search="{{ $search }}"
                            data-type="{{ $vehicle->typeKey() }}"
                            data-owner="{{ $vehicle->owner_type?->value ?? 'company' }}"
                            data-state="{{ $filterState }}"
                            data-model="{{ $vehicle->model }}"
                            data-cc="{{ $vehicle->displacement_cc }}"
                            data-soat="{{ $vehicle->soat_expires_at?->toDateString() }}"
                            data-review="{{ $vehicle->technical_review_expires_at?->toDateString() }}"
                        >
                            <td class="font-medium text-white">
                                {{ $vehicle->plate }}
                                <span class="fleet-sub"> · {{ $vehicle->ownerLabel() }} · {{ $vehicle->brand }}</span>
                            </td>
                            <td class="text-slate-300">{{ $vehicle->model ?: '—' }}</td>
                            <td class="text-slate-300">{{ $vehicle->line ?: '—' }}</td>
                            <td class="text-slate-300">{{ $vehicle->displacement_cc ? $vehicle->displacement_cc.' cc' : '—' }}</td>
                            <td class="text-slate-300">
                                {{ $soat }}
                                @if ($hasSoatPdf)
                                    <a class="ml-1 text-[11px] text-indigo-300" href="{{ route('company.supervision.vehicles.documents.show', [$vehicle, 'soat']) }}">PDF</a>
                                @endif
                            </td>
                            <td class="text-slate-300">
                                {{ $review }}
                                @if ($hasReviewPdf)
                                    <a class="ml-1 text-[11px] text-indigo-300" href="{{ route('company.supervision.vehicles.documents.show', [$vehicle, 'technical_review']) }}">PDF</a>
                                @endif
                            </td>
                            <td class="text-slate-200">{{ $stateLabel }}</td>
                            <td class="text-right">
                                <button type="button" data-fleet-manage class="inline-flex h-6 items-center rounded-full border border-slate-700 px-2.5 text-[11px] font-semibold text-slate-200 hover:bg-slate-800" @click.stop="openMenu(@js($menu), $event)">Gestionar</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-500">{{ $view === 'archived' ? 'Sin vehículos archivados.' : 'Sin vehículos registrados.' }}</td></tr>
                    @endforelse
                    @if ($vehicles->isNotEmpty())
                        <tr x-show="total > 0 && visible === 0" x-cloak>
                            <td colspan="8" class="px-4 py-6 text-center text-slate-500">Sin coincidencias.</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>

        <template x-teleport="body">
            <div
                x-show="menu"
                x-cloak
                data-fleet-menu
                class="fixed z-[70] w-40 rounded-lg border border-slate-700 bg-slate-900 py-1 text-left shadow-xl"
                :style="menuStyle"
                @click.outside="if (! $event.target.closest('[data-fleet-manage]')) menu = null"
            >
                <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-slate-200 hover:bg-slate-800" @click="openHistory(menu.history_url)">Historial</button>
                <template x-if="menu && menu.can_manage && ! menu.archived">
                    <div>
                        <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-slate-200 hover:bg-slate-800" @click="openEdit(menu.edit)">Editar</button>
                        <template x-if="menu.has_registry && menu.active">
                            <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-slate-200 hover:bg-slate-800" @click="ask('Desactivar vehículo', 'El vehículo dejará de estar disponible para abrir turno.', menu.deactivate_url)">Desactivar</button>
                        </template>
                        <template x-if="menu.has_registry && ! menu.active">
                            <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-emerald-300 hover:bg-slate-800" @click="ask('Activar vehículo', 'El vehículo volverá a estar disponible para abrir turno.', menu.activate_url)">Activar</button>
                        </template>
                        <template x-if="menu.has_registry">
                            <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-amber-300 hover:bg-slate-800" @click="ask('Archivar vehículo', 'El vehículo sale de la flota operativa. El historial de turnos se conserva.', menu.archive_url)">Archivar</button>
                        </template>
                    </div>
                </template>
                <template x-if="menu && menu.can_manage && menu.archived && menu.has_registry">
                    <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-emerald-300 hover:bg-slate-800" @click="ask('Desarchivar vehículo', 'El vehículo vuelve a la flota y queda activo.', menu.restore_url)">Desarchivar</button>
                </template>
                <template x-if="menu && menu.can_delete">
                    <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-red-300 hover:bg-slate-800" @click="ask('Eliminar vehículo', 'Se elimina el registro porque no tiene turnos.', menu.destroy_url, 'DELETE')">Eliminar</button>
                </template>
            </div>
        </template>

        <div x-show="filtersOpen" x-cloak class="fixed inset-0 z-[85] flex items-start justify-center p-4 pt-24 sm:items-center sm:pt-4" @keydown.escape.window="filtersOpen = false">
            <div class="absolute inset-0 bg-slate-950/70" @click="filtersOpen = false"></div>
            <div class="relative w-full max-w-[26rem] rounded-xl border border-slate-700 bg-slate-900 p-4 shadow-2xl" @period-change.window="setDraftPeriod($event.detail)">
                <p class="text-sm font-semibold text-white">Filtros</p>
                <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="block">
                        <span class="text-xs text-slate-500">Tipo</span>
                        <select x-model="draftType" class="{{ $selectClass }}">
                            <option value="">Todos</option>
                            <option value="carro">Carro</option>
                            <option value="moto">Moto</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-xs text-slate-500">Dueño</span>
                        <select x-model="draftOwner" class="{{ $selectClass }}">
                            <option value="">Todos</option>
                            <option value="company">Empresa</option>
                            <option value="user">Usuario</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-xs text-slate-500">Estado</span>
                        <select x-model="draftState" class="{{ $selectClass }}">
                            <option value="">Todos</option>
                            <option value="expired">Documentos vencidos</option>
                            <option value="missing">Sin fecha</option>
                            <option value="soon">Por vencer</option>
                            <option value="ok">Al día</option>
                            <option value="inactive">Inactivo</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-xs text-slate-500">Modelo</span>
                        <input type="text" x-model="draftModel" class="{{ $selectClass }}" placeholder="Todos">
                    </label>
                    <label class="block">
                        <span class="text-xs text-slate-500">Cilindraje</span>
                        <input type="number" min="1" max="10000" x-model="draftCc" class="{{ $selectClass }}" placeholder="Todos">
                    </label>
                    <div class="sm:col-span-2" @fleet-period-reset.window="$dispatch('period-reset')">
                        @include('modules.company.supervision.partials.period-picker', [
                            'from' => '',
                            'to' => '',
                            'periodOptional' => true,
                            'periodSubmit' => false,
                            'periodLayer' => 90,
                        ])
                        <p class="mt-1 text-[11px] text-slate-500">El periodo aplica a SOAT y tecnomecánica.</p>
                    </div>
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="h-9 rounded-lg bg-slate-800 px-3 text-xs font-semibold text-slate-300" @click="clearFilters()">Limpiar</button>
                    <button type="button" class="h-9 rounded-lg bg-indigo-600 px-3 text-xs font-semibold text-white" @click="applyFilters()">Aplicar</button>
                </div>
            </div>
        </div>

        @if ($canManage && $view !== 'archived')
        <div x-show="createOpen" x-cloak class="fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/80 p-4" role="dialog" aria-modal="true" @click.self="createOpen = false">
            <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl border border-slate-700 bg-slate-900 p-4 shadow-xl" @click.outside="createOpen = false">
                <div class="mb-3 flex items-center justify-between">
                    <h5 class="text-sm font-semibold text-white">Alta de vehículo</h5>
                    <button type="button" class="text-xs text-slate-400 hover:text-white" @click="createOpen = false">Cerrar</button>
                </div>
                <form method="POST" action="{{ route('company.supervision.vehicles.store') }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    @include('modules.company.supervision.partials.vehicle-form')
                    <div class="flex justify-end gap-2">
                        <button type="button" class="h-9 rounded-lg bg-slate-800 px-3 text-xs font-semibold text-slate-300" @click="createOpen = false">Cancelar</button>
                        <button type="submit" class="h-9 rounded-lg bg-indigo-600 px-3 text-xs font-semibold text-white">Registrar</button>
                    </div>
                </form>
            </div>
        </div>

        <div x-show="editOpen" x-cloak class="fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/80 p-4" role="dialog" aria-modal="true" @click.self="editOpen = false">
            <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl border border-slate-700 bg-slate-900 p-4 shadow-xl" @click.outside="editOpen = false">
                <div class="mb-3 flex items-center justify-between">
                    <h5 class="text-sm font-semibold text-white">Editar vehículo</h5>
                    <button type="button" class="text-xs text-slate-400 hover:text-white" @click="editOpen = false">Cerrar</button>
                </div>
                <form method="POST" :action="editUrl" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_vehicle_id" :value="editId">
                    @include('modules.company.supervision.partials.vehicle-form')
                    <div class="flex justify-end gap-2">
                        <button type="button" class="h-9 rounded-lg bg-slate-800 px-3 text-xs font-semibold text-slate-300" @click="editOpen = false">Cancelar</button>
                        <button type="submit" class="h-9 rounded-lg bg-indigo-600 px-3 text-xs font-semibold text-white">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        <div x-show="historyOpen" x-cloak class="fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/80 p-4" role="dialog" aria-modal="true">
            <div class="max-h-[85vh] w-full max-w-lg overflow-hidden rounded-xl border border-slate-700 bg-slate-900 shadow-xl" @click.outside="historyOpen = false">
                <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3">
                    <h5 class="text-sm font-semibold text-white">Historial</h5>
                    <button type="button" class="text-xs text-slate-400 hover:text-white" @click="historyOpen = false">Cerrar</button>
                </div>
                <div class="max-h-[70vh] overflow-y-auto p-4">
                    <p x-show="historyLoading" class="text-sm text-slate-400">Cargando…</p>
                    <p x-show="historyError" x-text="historyError" class="text-sm text-red-300"></p>
                    <div x-show="!historyLoading && !historyError" x-html="historyHtml"></div>
                </div>
            </div>
        </div>

        <div x-show="confirmOpen" x-cloak class="fixed inset-0 z-[95] flex items-center justify-center bg-slate-950/80 p-4" role="dialog" aria-modal="true">
            <div class="w-full max-w-sm rounded-xl border border-slate-700 bg-slate-900 p-4 shadow-xl" @click.outside="confirmOpen = false">
                <h5 class="text-sm font-semibold text-white" x-text="confirmTitle"></h5>
                <p class="mt-2 text-xs text-slate-400" x-text="confirmText"></p>
                <form method="POST" :action="confirmAction" class="mt-4 flex justify-end gap-2">
                    @csrf
                    <input type="hidden" name="_method" :value="confirmMethod">
                    <button type="button" class="h-9 rounded-lg bg-slate-800 px-3 text-xs font-semibold text-slate-300" @click="confirmOpen = false">Cancelar</button>
                    <button type="submit" class="h-9 rounded-lg bg-indigo-600 px-3 text-xs font-semibold text-white">Confirmar</button>
                </form>
            </div>
        </div>

        <button type="button" class="fleet-help-tab" @click="helpOpen = true" aria-label="Abrir ayuda">
            <span>Ayuda</span>
        </button>
        <div x-show="helpOpen" x-cloak class="fixed inset-0 z-[80]" role="dialog" aria-modal="true">
            <div class="absolute inset-0 bg-slate-950/50" @click="helpOpen = false"></div>
            <div class="absolute inset-y-0 right-0 w-[min(20rem,86vw)] overflow-y-auto border-l border-slate-700 bg-slate-900 p-4 text-sm text-slate-200 shadow-xl">
                <div class="flex items-center justify-between">
                    <p class="font-semibold text-white">Ayuda</p>
                    <button type="button" class="text-xs text-slate-400 hover:text-white" @click="helpOpen = false">Cerrar</button>
                </div>
                <ul class="mt-3 list-disc space-y-2 pl-4 text-xs text-slate-300">
                    <li>El buscador filtra al escribir por cualquier valor de la grilla.</li>
                    <li>Filtros recorta por tipo, dueño, estado, modelo, cilindraje y periodo de SOAT o tecnomecánica.</li>
                    <li>Los indicadores cuentan la flota que no está archivada.</li>
                    <li>Carros y motos salen del tipo registrado. Sin tipo no suma en esas dos cifras.</li>
                    <li>La fila se pinta según el estado y la grilla pone primero lo más grave.</li>
                    <li>Si hay más filas de las que caben en la pantalla, la grilla hace scroll interno.</li>
                    <li>Desactivar deja el vehículo fuera del alta de turno. Archivar lo saca de la flota y lo deja en Archivados. El historial de turnos se conserva.</li>
                    <li>Archivados abre la grilla de vehículos archivados, con el mismo buscador y filtros.</li>
                    <li>Eliminar solo aparece si el vehículo no tiene turnos.</li>
                    <li>El dueño, empresa o usuario, solo lo cambia quien tenga Registro de vehículos en Gestionar.</li>
                    <li>Si cambia la fecha de SOAT o tecnomecánica, adjunte el PDF.</li>
                </ul>
            </div>
        </div>
    </div>
</x-company-layout>
