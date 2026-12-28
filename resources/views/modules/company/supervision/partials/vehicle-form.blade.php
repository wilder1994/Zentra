@php
    $prefix = $prefix ?? 'form';
@endphp
<div class="grid grid-cols-2 gap-2">
    <label class="text-xs text-slate-400">Placa
        <input type="text" name="plate" required class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white" x-model="form.plate">
    </label>
    <label class="text-xs text-slate-400">Marca
        <input type="text" name="brand" required class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white" x-model="form.brand">
    </label>
    <label class="text-xs text-slate-400">Línea
        <input type="text" name="line" class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white" x-model="form.line">
    </label>
    <label class="text-xs text-slate-400">Modelo
        <input type="text" name="model" class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white" x-model="form.model">
    </label>
    <label class="text-xs text-slate-400">Tipo
        <select name="type" class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white" x-model="form.type">
            <option value="">Sin tipo</option>
            <option value="carro">Carro</option>
            <option value="moto">Moto</option>
        </select>
    </label>
    <label class="text-xs text-slate-400">Cilindraje
        <input type="number" name="displacement_cc" min="1" max="10000" class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white" x-model="form.displacement_cc">
    </label>
    @if ($canAssignOwner)
        <label class="text-xs text-slate-400">Dueño
            <select name="owner_type" class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white" x-model="form.owner_type">
                <option value="company">Empresa</option>
                <option value="user">Usuario</option>
            </select>
        </label>
        <label class="text-xs text-slate-400" x-show="form.owner_type === 'user'">Usuario
            <select name="owner_id" class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white" x-model="form.owner_id">
                <option value="">Seleccione</option>
                @foreach ($owners as $owner)
                    <option value="{{ $owner->id }}">{{ $owner->name }} · {{ $owner->username }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <label class="text-xs text-slate-400">Vence SOAT
        <input type="date" name="soat_expires_at" class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white" x-model="form.soat_expires_at">
    </label>
    <label class="text-xs text-slate-400">Vence tecnomecánica
        <input type="date" name="technical_review_expires_at" class="mt-1 w-full h-9 rounded-lg bg-slate-950 border border-slate-700 px-3 text-sm text-white" x-model="form.technical_review_expires_at">
    </label>
</div>
<div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
    @include('modules.company.supervision.partials.vehicle-pdf-field', ['name' => 'soat_pdf', 'label' => 'SOAT'])
    @include('modules.company.supervision.partials.vehicle-pdf-field', ['name' => 'technical_review_pdf', 'label' => 'tecnomecánica'])
</div>
