<div class="space-y-3">
    <p class="text-sm text-slate-400">La operación diaria del Observatorio no cambia. Aquí se parametriza el motor. Guardar exige el permiso de gestionar ajustes.</p>
    <div class="grid gap-3 sm:grid-cols-2">
        @foreach ($sections as $section)
            <a href="{{ route('company.observatory.types.index', array_filter(['seccion' => $section['seccion'] !== '' ? $section['seccion'] : null])) }}"
               class="rounded-xl border border-slate-800 bg-slate-950/70 p-4 transition hover:border-indigo-500/50">
                <p class="text-sm font-semibold text-white">{{ $section['title'] }}</p>
                <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ $section['text'] }}</p>
            </a>
        @endforeach
    </div>
</div>
