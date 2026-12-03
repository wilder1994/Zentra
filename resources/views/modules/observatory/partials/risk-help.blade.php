@php
    $guide = $guide ?? 'hub';
    $parameters = $parameters ?? null;
    $manual = match ($guide) {
        'motor' => [
            'title' => 'Umbrales y pesos',
            'purpose' => 'Arma R comuna, R sede y el semáforo 0–100.',
            'steps' => [
                ['n' => '1', 'title' => 'Reparte 100', 'text' => 'α es la comuna. β es la sede y se calcula solo: 100 − α.'],
                ['n' => '2', 'title' => 'Bono γ', 'text' => 'Suma si la comuna y los reportes activos están altos a la vez.'],
                ['n' => '3', 'title' => 'Vida media', 'text' => 'Días para que un reporte pese la mitad. No borra el historial.'],
                ['n' => '4', 'title' => 'Semáforo', 'text' => 'Los umbrales pintan R final de 0 a 100. No son la matriz 5×5.'],
                ['n' => '5', 'title' => 'Guardar', 'text' => 'Historial muestra el antes y el después. Luego pulsa Guardar.'],
            ],
        ],
        'delitos' => [
            'title' => 'Delitos',
            'purpose' => 'Impacto × probabilidad. El peso entra a R comuna.',
            'steps' => [
                ['n' => '1', 'title' => '1 a 5', 'text' => 'Impacto por probabilidad. El cruce es el producto, de 1 a 25.'],
                ['n' => '2', 'title' => 'Peso', 'text' => '(cruce / 25) × 10. Ese número usa las cifras por comuna.'],
                ['n' => '3', 'title' => 'Matriz', 'text' => 'Abajo solo se consulta. Los saltos (16 → 20) son el producto, no el semáforo 0–100.'],
                ['n' => '4', 'title' => 'Guardar', 'text' => 'Edita la fila y guarda. Si ya tiene cifras, archívalo: no lo borres.'],
            ],
        ],
        'reportes' => [
            'title' => 'Reportes',
            'purpose' => 'Impacto × urgencia. El peso entra a R sede.',
            'steps' => [
                ['n' => '1', 'title' => '1 a 5', 'text' => 'Misma matriz que los delitos, con urgencia en vez de probabilidad.'],
                ['n' => '2', 'title' => 'Matriz', 'text' => 'Los colores son los del semáforo, pero la escala es 1–25, no 0–100.'],
                ['n' => '3', 'title' => 'Guardar', 'text' => 'No borres un tipo que ya tiene reportes.'],
            ],
        ],
        'comunas' => [
            'title' => 'Cifras por comuna',
            'purpose' => 'Casos del año. No salen de los reportes de la sede.',
            'steps' => [
                ['n' => '1', 'title' => 'Año', 'text' => 'Elige el año. Comunas y veredas van en tablas aparte.'],
                ['n' => '2', 'title' => 'Buscar', 'text' => 'El buscador oculta columnas. Enter no guarda. Lo oculto se conserva al guardar.'],
                ['n' => '3', 'title' => 'Guardar', 'text' => 'Escribe los casos y pulsa Guardar. El mapa usa esas cifras.'],
            ],
        ],
        'log' => [
            'title' => 'Log',
            'purpose' => 'Cruce, decaimiento y aporte que ya entra en R sede.',
            'steps' => [
                ['n' => '1', 'title' => '20 filas', 'text' => 'Del más reciente al más antiguo.'],
                ['n' => '2', 'title' => '0–10', 'text' => 'El aporte: crítico desde 8, alto desde 4.8, medio desde 2.4. No uses 30 / 60 / 80.'],
                ['n' => '3', 'title' => 'Cerrado', 'text' => 'Si el factor es menor que 100 %, la celda dice «Cerrado · factor N%».'],
                ['n' => '4', 'title' => 'Filtros', 'text' => 'Busca o acota. Limpiar deja solo esta pantalla.'],
            ],
        ],
        default => [
            'title' => 'Motor de riesgos',
            'purpose' => 'Cuatro pantallas. Esta ayuda cambia en cada una.',
            'steps' => [
                ['n' => '1', 'title' => 'Umbrales', 'text' => 'Fórmula y semáforo 0–100.'],
                ['n' => '2', 'title' => 'Delitos y reportes', 'text' => 'Matriz 5×5.'],
                ['n' => '3', 'title' => 'Log y cifras', 'text' => 'Aporte de cada reporte y casos del año por comuna.'],
            ],
        ],
    };
@endphp
<div x-data="{ help: false }" class="shrink-0">
    <button type="button" @click="help = true" class="text-sm text-slate-300 hover:text-white">Ayuda</button>
    <template x-teleport="body">
        <div x-show="help" x-cloak class="fixed inset-0 z-[90] flex items-center justify-center p-4" role="dialog" aria-modal="true" @keydown.escape.window="help = false">
            <div class="absolute inset-0 bg-slate-950/80" @click="help = false"></div>
            <div class="relative w-full max-w-lg rounded-xl border border-slate-700 bg-slate-900 p-5 shadow-xl">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold text-white">{{ $manual['title'] }}</h3>
                        <p class="mt-1 text-xs text-slate-400">{{ $manual['purpose'] }}</p>
                    </div>
                    <button type="button" class="text-xs text-slate-400 hover:text-white" @click="help = false">Cerrar</button>
                </div>
                @if ($parameters)
                    <div class="mb-3 flex flex-wrap gap-1.5">
                        <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold" style="{{ $parameters->bandStyle('BAJO') }}">Bajo 0–100</span>
                        <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold" style="{{ $parameters->bandStyle('MEDIO') }}">Medio</span>
                        <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold" style="{{ $parameters->bandStyle('ALTO') }}">Alto</span>
                        <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold" style="{{ $parameters->bandStyle('CRITICO') }}">Crítico</span>
                    </div>
                @endif
                <ol class="space-y-2">
                    @foreach ($manual['steps'] as $step)
                        <li class="flex items-start gap-2">
                            <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-[10px] font-semibold text-white">{{ $step['n'] }}</span>
                            @if (! $loop->last)
                                <span class="sr-only">sigue</span>
                            @endif
                            <span class="min-w-0 text-xs leading-relaxed text-slate-300">
                                <span class="font-semibold text-white">{{ $step['title'] }}</span>
                                <span class="text-slate-500"> → </span>
                                {{ $step['text'] }}
                            </span>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </template>
</div>
