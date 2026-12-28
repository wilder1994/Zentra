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
        <div class="relative text-xs text-slate-400" x-show="form.owner_type === 'user'" @click.outside="ownerOpen = false">
            Usuario
            <input type="hidden" name="owner_id" :value="form.owner_id" :required="form.owner_type === 'user'">
            <input
                type="search"
                x-model="ownerQuery"
                @focus="openOwnerList()"
                @input="form.owner_id = ''; ownerOpen = true; ownerActive = 0"
                @keydown.arrow-down.prevent="moveOwner(1)"
                @keydown.arrow-up.prevent="moveOwner(-1)"
                @keydown.enter.prevent="pickOwner(ownerMatches[ownerActive])"
                @keydown.escape="ownerOpen = false"
                placeholder="Nombre o cédula"
                autocomplete="off"
                role="combobox"
                :aria-expanded="ownerOpen"
                class="mt-1 h-9 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white placeholder:text-slate-500"
            >
            <ul
                x-show="ownerOpen"
                x-cloak
                class="absolute z-30 mt-1 max-h-48 w-full overflow-y-auto rounded-lg border border-slate-700 bg-slate-900 py-1 shadow-xl"
                role="listbox"
            >
                <template x-for="(owner, i) in ownerMatches" :key="owner.id">
                    <li
                        role="option"
                        :aria-selected="i === ownerActive"
                        @mousedown.prevent="pickOwner(owner)"
                        @mouseenter="ownerActive = i"
                        :class="i === ownerActive ? 'bg-slate-800 text-white' : 'text-slate-300'"
                        class="flex cursor-pointer items-baseline justify-between gap-2 px-3 py-1.5 text-sm"
                    >
                        <span class="truncate" x-text="owner.name"></span>
                        <span class="shrink-0 text-[11px] text-slate-500" x-text="owner.document_number || owner.username"></span>
                    </li>
                </template>
                <li x-show="ownerMatches.length === 0" class="px-3 py-1.5 text-sm text-slate-500">Sin coincidencias</li>
            </ul>
        </div>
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
