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
    @endphp

    <div
        class="space-y-4"
        x-data="{
            createOpen: @js($openCreate),
            editOpen: @js($openEdit),
            historyOpen: false,
            historyLoading: false,
            historyHtml: '',
            historyError: '',
            helpOpen: false,
            confirmOpen: false,
            confirmTitle: '',
            confirmText: '',
            confirmAction: '',
            confirmMethod: 'POST',
            form: @js($blank),
            editUrl: @js($openEdit ? route('company.supervision.vehicles.update', $editId) : ''),
            editId: @js($editId),
            openCreate() {
                this.form = { plate: '', brand: '', line: '', model: '', type: '', displacement_cc: '', owner_type: 'company', owner_id: '', soat_expires_at: '', technical_review_expires_at: '' };
                this.createOpen = true;
            },
            openEdit(vehicle) {
                this.form = vehicle;
                this.editId = vehicle.id;
                this.editUrl = vehicle.update_url;
                this.editOpen = true;
            },
            async openHistory(url) {
                this.historyOpen = true;
                this.historyLoading = true;
                this.historyError = '';
                this.historyHtml = '';
                try {
                    const res = await fetch(url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    if (! res.ok) throw new Error('No se pudo cargar el historial.');
                    this.historyHtml = await res.text();
                } catch (e) {
                    this.historyError = e?.message || 'Error al cargar.';
                } finally {
                    this.historyLoading = false;
                }
            },
            ask(title, text, action, method) {
                this.confirmTitle = title;
                this.confirmText = text;
                this.confirmAction = action;
                this.confirmMethod = method || 'POST';
                this.confirmOpen = true;
            },
        }"
        x-on:keydown.escape.window="createOpen = false; editOpen = false; historyOpen = false; helpOpen = false; confirmOpen = false"
    >
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('company.supervision.index') }}" class="inline-flex h-9 items-center rounded-lg border border-slate-700 px-3 text-sm font-medium text-slate-200 hover:bg-slate-800">Volver</a>
            <button type="button" class="inline-flex h-9 items-center rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white hover:bg-indigo-500" @click="openCreate()">Alta de vehículo</button>
        </div>

        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
            @foreach ([
                ['Total', $kpis['total']],
                ['Carros', $kpis['cars']],
                ['Motos', $kpis['motos']],
                ['Empresa', $kpis['company']],
                ['Usuarios', $kpis['users']],
                ['Documentos vencidos', $kpis['expired']],
            ] as [$label, $value])
                <div class="rounded-xl border border-slate-800 bg-slate-900 px-3 py-3">
                    <p class="text-[11px] uppercase tracking-wide text-slate-500">{{ $label }}</p>
                    <p class="mt-1 text-xl font-semibold {{ $label === 'Documentos vencidos' && $value > 0 ? 'text-red-300' : 'text-white' }}">{{ $value }}</p>
                </div>
            @endforeach
        </div>

        @if ($errors->any())
            <x-ui.field-error :messages="$errors->all()" />
        @endif

        <div class="overflow-visible rounded-xl border border-slate-800">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-900/80 text-xs uppercase text-slate-400">
                    <tr>
                        <th class="px-3 py-3 text-left">Placa</th>
                        <th class="px-3 py-3 text-left">Modelo</th>
                        <th class="px-3 py-3 text-left">Línea</th>
                        <th class="px-3 py-3 text-left">Cilindraje</th>
                        <th class="px-3 py-3 text-left">SOAT</th>
                        <th class="px-3 py-3 text-left">Tecnomecánica</th>
                        <th class="px-3 py-3 text-left">Estado</th>
                        <th class="px-3 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse ($vehicles as $vehicle)
                        @php
                            $status = $vehicle->document_status;
                            $docs = $vehicle->documents->keyBy(fn ($doc) => $doc->kind->value);
                            $archived = $vehicle->isArchived();
                            $inactive = ! $archived && ! ($vehicle->is_active ?? true);
                            $rowClass = match (true) {
                                $archived => 'bg-slate-900/40',
                                $inactive => 'bg-slate-800/50',
                                (bool) ($status['blocked'] ?? false) => 'bg-red-900/30',
                                (bool) ($status['alert'] ?? false) || collect($status['items'] ?? [])->contains(fn (array $item) => $item['state'] === 'missing') => 'bg-amber-900/30',
                                default => 'bg-emerald-900/30',
                            };
                            $stateLabel = match (true) {
                                $archived => 'Archivado',
                                $inactive => 'Inactivo',
                                (bool) ($status['blocked'] ?? false) => 'Documentos vencidos',
                                (bool) ($status['alert'] ?? false) => 'Por vencer',
                                collect($status['items'] ?? [])->contains(fn (array $item) => $item['state'] === 'missing') => 'Sin fecha',
                                default => 'Al día',
                            };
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
                        @endphp
                        <tr class="{{ $rowClass }}">
                            <td class="px-3 py-3 font-medium text-white">
                                {{ $vehicle->plate }}
                                <span class="mt-0.5 block text-[11px] font-normal text-slate-400">{{ $vehicle->ownerLabel() }} · {{ $vehicle->brand }}</span>
                            </td>
                            <td class="px-3 py-3 text-slate-300">{{ $vehicle->model ?: '—' }}</td>
                            <td class="px-3 py-3 text-slate-300">{{ $vehicle->line ?: '—' }}</td>
                            <td class="px-3 py-3 text-slate-300">{{ $vehicle->displacement_cc ? $vehicle->displacement_cc.' cc' : '—' }}</td>
                            <td class="px-3 py-3 text-slate-300">
                                {{ $vehicle->soat_expires_at?->format('d/m/Y') ?? 'Sin fecha' }}
                                @if (filled($docs->get('soat')?->pdf_path))
                                    <a class="mt-0.5 block text-[11px] text-indigo-300" href="{{ route('company.supervision.vehicles.documents.show', [$vehicle, 'soat']) }}">PDF</a>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-slate-300">
                                {{ $vehicle->technical_review_expires_at?->format('d/m/Y') ?? 'Sin fecha' }}
                                @if (filled($docs->get('technical_review')?->pdf_path))
                                    <a class="mt-0.5 block text-[11px] text-indigo-300" href="{{ route('company.supervision.vehicles.documents.show', [$vehicle, 'technical_review']) }}">PDF</a>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-xs text-slate-200">{{ $stateLabel }}</td>
                            <td class="relative px-3 py-3 text-right" x-data="{ menu: false }" @click.outside="menu = false">
                                <button type="button" class="inline-flex h-7 items-center rounded-full border border-slate-700 px-3 text-[11px] font-semibold text-slate-200 hover:bg-slate-800" @click="menu = !menu">Gestionar</button>
                                <div x-show="menu" x-cloak class="absolute right-3 z-30 mt-1 w-40 rounded-lg border border-slate-700 bg-slate-900 py-1 text-left shadow-xl">
                                    <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-slate-200 hover:bg-slate-800" @click="menu = false; openHistory(@js(route('company.supervision.vehicles.history', $vehicle)))">Historial</button>
                                    @unless ($archived)
                                        <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-slate-200 hover:bg-slate-800" @click="menu = false; openEdit(@js($payload))">Editar</button>
                                        @if ($hasRegistry)
                                            @if ($vehicle->is_active ?? true)
                                                <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-slate-200 hover:bg-slate-800" @click="menu = false; ask('Desactivar vehículo', 'El vehículo dejará de estar disponible para abrir turno.', @js(route('company.supervision.vehicles.deactivate', $vehicle)))">Desactivar</button>
                                            @else
                                                <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-emerald-300 hover:bg-slate-800" @click="menu = false; ask('Activar vehículo', 'El vehículo volverá a estar disponible para abrir turno.', @js(route('company.supervision.vehicles.activate', $vehicle)))">Activar</button>
                                            @endif
                                            <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-amber-300 hover:bg-slate-800" @click="menu = false; ask('Archivar vehículo', 'El vehículo sale de la flota operativa. El historial de turnos se conserva.', @js(route('company.supervision.vehicles.archive', $vehicle)))">Archivar</button>
                                        @endif
                                    @else
                                        @if ($hasRegistry)
                                            <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-emerald-300 hover:bg-slate-800" @click="menu = false; ask('Desarchivar vehículo', 'El vehículo vuelve a la flota y queda activo.', @js(route('company.supervision.vehicles.restore', $vehicle)))">Desarchivar</button>
                                        @endif
                                    @endunless
                                    @if ((int) $vehicle->shifts_count === 0)
                                        <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-red-300 hover:bg-slate-800" @click="menu = false; ask('Eliminar vehículo', 'Se elimina el registro porque no tiene turnos.', @js(route('company.supervision.vehicles.destroy', $vehicle)), 'DELETE')">Eliminar</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">Sin vehículos registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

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
                    <li>Los indicadores cuentan la flota que no está archivada.</li>
                    <li>Carros y motos salen del tipo registrado. Sin tipo no suma en esas dos cifras.</li>
                    <li>La fila se pinta según el estado: al día, por vencer o sin fecha, documentos vencidos, inactivo o archivado.</li>
                    <li>Desactivar deja el vehículo fuera del alta de turno. Archivar lo saca de la flota y conserva los turnos.</li>
                    <li>Eliminar solo aparece si el vehículo no tiene turnos.</li>
                    <li>El dueño, empresa o usuario, solo lo cambia un administrador o quien tenga Supervisión en Gestionar.</li>
                    <li>Si cambia la fecha de SOAT o tecnomecánica, adjunte el PDF.</li>
                </ul>
            </div>
        </div>
    </div>
</x-company-layout>
