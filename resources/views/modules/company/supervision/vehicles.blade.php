<x-company-layout title="Registro de vehículos">
    <div class="space-y-6">
        <div class="rounded-xl border border-slate-800 bg-slate-900 overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-800">
                <h3 class="text-sm font-semibold text-white">Alertas de documentos</h3>
                <p class="text-xs text-slate-500 mt-1">SOAT y tecnomecánica vencidos, por vencer en 30 días o sin fecha.</p>
            </div>
            <div class="divide-y divide-slate-800">
                @forelse ($alerts as $vehicle)
                    @php $status = $vehicle->document_status; @endphp
                    <div class="px-4 py-3 text-sm">
                        <p class="text-white font-medium">{{ $vehicle->plate }} · {{ $vehicle->ownerLabel() }}</p>
                        <p class="text-xs mt-1 {{ ($status['blocked'] ?? false) ? 'text-red-300' : 'text-amber-300' }}">
                            {{ $status['message'] ?? 'Falta fecha de SOAT o tecnomecánica.' }}
                        </p>
                    </div>
                @empty
                    <p class="px-4 py-8 text-sm text-slate-500 text-center">No hay documentos vencidos ni por vencer.</p>
                @endforelse
            </div>
        </div>

        <div class="grid lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 rounded-xl border border-slate-800 bg-slate-900 overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-800">
                    <h3 class="text-sm font-semibold text-white">Registro de vehículos</h3>
                    <p class="text-xs text-slate-500 mt-1">Flota de la empresa y vehículos personales de los usuarios de campo.</p>
                </div>
                <div class="divide-y divide-slate-800">
                    @forelse ($vehicles as $vehicle)
                        @php
                            $status = $vehicle->document_status;
                            $docs = $vehicle->documents->keyBy(fn ($doc) => $doc->kind->value);
                        @endphp
                        <div x-data="{ editing: false }" class="px-4 py-3 space-y-3">
                            <div x-show="!editing" class="flex flex-wrap items-start justify-between gap-3">
                                <div class="text-sm space-y-1">
                                    <p class="text-white font-medium">{{ $vehicle->displayName() }}</p>
                                    <p class="text-xs text-slate-400">Dueño: {{ $vehicle->ownerLabel() }} · {{ $vehicle->last_km }} km</p>
                                    <p class="text-xs {{ ($status['blocked'] ?? false) ? 'text-red-300' : (($status['alert'] ?? false) ? 'text-amber-300' : 'text-slate-400') }}">
                                        SOAT: {{ $vehicle->soat_expires_at?->format('d/m/Y') ?? 'Sin fecha' }}
                                        · Tecnomecánica: {{ $vehicle->technical_review_expires_at?->format('d/m/Y') ?? 'Sin fecha' }}
                                    </p>
                                    <p class="text-xs text-slate-500">
                                        @if (filled($docs->get('soat')?->pdf_path))
                                            <a class="text-indigo-300" href="{{ route('company.supervision.vehicles.documents.show', [$vehicle, 'soat']) }}">PDF SOAT</a>
                                        @else
                                            Sin PDF SOAT
                                        @endif
                                        ·
                                        @if (filled($docs->get('technical_review')?->pdf_path))
                                            <a class="text-indigo-300" href="{{ route('company.supervision.vehicles.documents.show', [$vehicle, 'technical_review']) }}">PDF tecnomecánica</a>
                                        @else
                                            Sin PDF tecnomecánica
                                        @endif
                                    </p>
                                </div>
                                <button type="button" @click="editing = true" class="text-xs text-indigo-300">Editar</button>
                            </div>
                            <form x-show="editing" x-cloak method="POST" action="{{ route('company.supervision.vehicles.update', $vehicle) }}" enctype="multipart/form-data" class="space-y-3">
                                @csrf
                                @method('PUT')
                                <div class="grid grid-cols-2 gap-2">
                                    <label class="text-xs text-slate-400">Placa
                                        <input type="text" name="plate" value="{{ $vehicle->plate }}" required class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                                    </label>
                                    <label class="text-xs text-slate-400">Marca
                                        <input type="text" name="brand" value="{{ $vehicle->brand }}" required class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                                    </label>
                                    <label class="text-xs text-slate-400">Vence SOAT
                                        <input type="date" name="soat_expires_at" value="{{ $vehicle->soat_expires_at?->toDateString() }}" class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                                    </label>
                                    <label class="text-xs text-slate-400">Vence tecnomecánica
                                        <input type="date" name="technical_review_expires_at" value="{{ $vehicle->technical_review_expires_at?->toDateString() }}" class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                                    </label>
                                    @include('modules.company.supervision.partials.vehicle-pdf-field', ['name' => 'soat_pdf', 'label' => 'SOAT'])
                                    @include('modules.company.supervision.partials.vehicle-pdf-field', ['name' => 'technical_review_pdf', 'label' => 'tecnomecánica'])
                                </div>
                                <div class="flex gap-2">
                                    <button type="submit" class="h-9 px-3 rounded-lg bg-indigo-600 text-xs font-semibold text-white">Guardar</button>
                                    <button type="button" @click="editing = false" class="h-9 px-3 rounded-lg bg-slate-800 text-xs font-semibold text-slate-300">Cancelar</button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('company.supervision.vehicles.documents.store', $vehicle) }}" enctype="multipart/form-data" class="space-y-2"
                                x-data="{
                                    dragging: false,
                                    hovered: false,
                                    fileName: '',
                                    error: '',
                                    sending: false,
                                    pick() { this.$refs.pdf.click(); },
                                    take(file) {
                                        if (!file) return;
                                        const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name || '');
                                        if (!isPdf) { this.error = 'Solo se permiten archivos PDF.'; this.clear(false); return; }
                                        if (file.size > 5 * 1024 * 1024) { this.error = 'El PDF no puede superar 5 MB.'; this.clear(false); return; }
                                        const dt = new DataTransfer();
                                        dt.items.add(file);
                                        this.$refs.pdf.files = dt.files;
                                        this.fileName = file.name;
                                        this.error = '';
                                    },
                                    clear(resetError = true) {
                                        this.$refs.pdf.value = '';
                                        this.fileName = '';
                                        if (resetError) this.error = '';
                                    },
                                    onDrop(event) {
                                        this.dragging = false;
                                        this.take(event.dataTransfer?.files?.[0]);
                                    },
                                    onPaste(event) {
                                        const active = this.hovered || this.$root.contains(document.activeElement);
                                        if (!active) return;
                                        const file = event.clipboardData?.files?.[0];
                                        if (!file) return;
                                        event.preventDefault();
                                        this.take(file);
                                    },
                                    submit(event) {
                                        if (!this.$refs.pdf.files.length) {
                                            event.preventDefault();
                                            event.stopImmediatePropagation();
                                            this.error = 'Seleccione, arrastre o pegue un PDF.';
                                            this.$refs.zone.focus();
                                            return;
                                        }
                                        this.sending = true;
                                    },
                                }"
                                @mouseenter="hovered = true"
                                @mouseleave="hovered = false"
                                @paste.window="onPaste($event)"
                                @submit.capture="submit($event)">
                                @csrf
                                <div class="grid sm:grid-cols-2 gap-2">
                                    <label class="text-xs text-slate-400">Documento
                                        <select name="kind" class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                                            <option value="soat">SOAT</option>
                                            <option value="technical_review">Tecnomecánica</option>
                                        </select>
                                    </label>
                                    <label class="text-xs text-slate-400">Nueva fecha de vencimiento (opcional)
                                        <input type="date" name="expires_at" class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                                    </label>
                                </div>
                                <input x-ref="pdf" type="file" name="pdf" accept="application/pdf" class="hidden" @change="take($event.target.files[0])">
                                <div class="flex flex-col sm:flex-row sm:items-stretch gap-2">
                                    <div x-ref="zone" tabindex="0" role="button" data-pdf-dropzone
                                        @click="pick()"
                                        @keydown.enter.prevent="pick()"
                                        @keydown.space.prevent="pick()"
                                        @dragover.prevent="dragging = true"
                                        @dragleave.prevent="dragging = false"
                                        @drop.prevent="onDrop($event)"
                                        :class="dragging ? 'border-indigo-400 bg-indigo-950/30' : 'border-slate-600 bg-slate-950/80 hover:border-slate-500'"
                                        class="flex-1 min-w-0 cursor-pointer rounded-lg border-2 border-dashed px-3 py-2 text-center outline-none focus:ring-1 focus:ring-indigo-500/40">
                                        <template x-if="!fileName">
                                            <div>
                                                <p class="text-xs text-slate-200">Seleccione, arrastre o pegue el PDF</p>
                                                <p class="text-[11px] text-slate-500">Clic, arrastrar o Ctrl+V · máximo 5 MB</p>
                                            </div>
                                        </template>
                                        <template x-if="fileName">
                                            <div class="flex items-center justify-center gap-3 h-full">
                                                <p class="text-xs text-emerald-300 truncate" x-text="fileName"></p>
                                                <button type="button" @click.stop="clear()" class="text-xs text-slate-400 hover:text-white">Quitar</button>
                                            </div>
                                        </template>
                                    </div>
                                    <button type="submit" :disabled="sending" class="sm:w-28 rounded-lg bg-slate-800 px-3 py-2 text-xs font-semibold text-white disabled:opacity-60" x-text="sending ? 'Subiendo…' : 'Subir PDF'">Subir PDF</button>
                                </div>
                                <p x-show="error" x-text="error" x-cloak class="text-xs text-red-300"></p>
                            </form>
                        </div>
                    @empty
                        <p class="px-4 py-8 text-sm text-slate-500 text-center">Sin vehículos registrados.</p>
                    @endforelse
                </div>
            </div>

            <div class="rounded-xl border border-slate-800 bg-slate-900 p-4 h-fit">
                <h3 class="text-sm font-semibold text-white mb-3">Nuevo vehículo</h3>
                <form method="POST" action="{{ route('company.supervision.vehicles.store') }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <input type="text" name="plate" value="{{ old('plate') }}" required placeholder="Placa" class="w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                    <input type="text" name="brand" value="{{ old('brand') }}" required placeholder="Marca" class="w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                    <input type="text" name="line" value="{{ old('line') }}" placeholder="Línea" class="w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                    <input type="text" name="model" value="{{ old('model') }}" placeholder="Modelo" class="w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                    <label for="new-owner-type" class="block text-xs text-slate-400">Dueño</label>
                    <select id="new-owner-type" name="owner_type" required class="w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                        <option value="company" @selected(old('owner_type', 'company') === 'company')>Empresa</option>
                        <option value="user" @selected(old('owner_type') === 'user')>Usuario</option>
                    </select>
                    <select name="owner_id" class="w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                        <option value="">Usuario dueño (si aplica)</option>
                        @foreach ($owners as $owner)
                            <option value="{{ $owner->id }}" @selected((string) old('owner_id') === (string) $owner->id)>{{ $owner->name }} · {{ $owner->username }}</option>
                        @endforeach
                    </select>
                    <label for="new-soat" class="block text-xs text-slate-400">Vence SOAT</label>
                    <input id="new-soat" type="date" name="soat_expires_at" value="{{ old('soat_expires_at') }}" class="w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                    @include('modules.company.supervision.partials.vehicle-pdf-field', ['name' => 'soat_pdf', 'label' => 'SOAT'])
                    <label for="new-tm" class="block text-xs text-slate-400">Vence tecnomecánica</label>
                    <input id="new-tm" type="date" name="technical_review_expires_at" value="{{ old('technical_review_expires_at') }}" class="w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white">
                    @include('modules.company.supervision.partials.vehicle-pdf-field', ['name' => 'technical_review_pdf', 'label' => 'tecnomecánica'])
                    <x-ui.field-error :messages="$errors->all()" />
                    <button type="submit" class="w-full h-9 rounded-lg bg-indigo-600 text-sm font-semibold text-white">Registrar vehículo</button>
                </form>
            </div>
        </div>
    </div>
</x-company-layout>
