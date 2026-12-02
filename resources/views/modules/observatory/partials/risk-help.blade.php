@php
    $section = $section ?? '';
    $axis = $axis ?? 'exogeno';
    $guide = match (true) {
        $section === 'motor' => [
            'title' => 'Motor de riesgos',
            'purpose' => 'Define los pesos, la vida media, la escala, el semáforo y el trato de un folio cerrado.',
            'how' => 'R comuna, R sede y R final siguen en 0–100. El factor de un folio cerrado nace en 100 %. Bajarlo atenúa el aporte ya decaído, sin borrar el historial.',
            'do' => 'Ajusta los valores, anota la última y la próxima revisión, y guarda. Cada cambio queda en el historial de abajo.',
        ],
        $section === 'catalogo' && $axis === 'endogeno' => [
            'title' => 'Catálogo endógeno',
            'purpose' => 'Califica el riesgo de la sede: impacto por urgencia, en una matriz 5×5.',
            'how' => 'El cruce es 1–25 y el peso es 0–10. Ese peso entra a R sede. La matriz de abajo solo se consulta.',
            'do' => 'Edita el nombre, el color y los ejes 1–5, y guarda la fila. No borres un tipo que ya tiene reportes.',
        ],
        $section === 'catalogo' => [
            'title' => 'Catálogo exógeno',
            'purpose' => 'Califica el delito de la comuna: impacto por probabilidad, en una matriz 5×5.',
            'how' => 'El cruce es 1–25 y el peso es 0–10. Ese peso entra a R comuna cuando cargas las cifras del año.',
            'do' => 'Edita el delito y guarda la fila. Si ya tiene cifras, archívalo en lugar de eliminarlo.',
        ],
        $section === 'comunas' => [
            'title' => 'Delitos por comuna y veredas',
            'purpose' => 'Carga los casos del año que alimentan R comuna. No salen de los reportes de la sede.',
            'how' => 'Hay una tabla de comunas y otra de veredas. Ocultar una columna no la borra al guardar.',
            'do' => 'Elige el año, escribe los casos y pulsa Guardar. El mapa usa esas cifras.',
        ],
        $section === 'log' => [
            'title' => 'Log de reportes',
            'purpose' => 'Muestra el cruce, el decaimiento y el aporte que ya entra en R sede.',
            'how' => 'La página trae 20 reportes, del más reciente al más antiguo. El nivel del aporte está en 0–10 y no se compara con 30 / 60 / 80. Si el folio está cerrado y el factor es menor que 100 %, el aporte ya viene multiplicado.',
            'do' => 'Busca por reporte, instalación, comuna o tipo. Abre Filtros para acotar instalación, tipo, banda del cruce, folio y fechas. Limpiar deja solo esta sección.',
        ],
        default => [
            'title' => 'Parametrización de riesgos',
            'purpose' => 'Agrupa el motor, los catálogos 5×5, las cifras por comuna y el log de reportes.',
            'how' => 'Nada de esta pantalla recalcula solo. Cada tarjeta abre su sección. R comuna, R sede y R final siguen en 0–100.',
            'do' => 'Entra a la tarjeta que vas a revisar. En cada una, Ayuda explica esa sección.',
        ],
    };
@endphp
<div x-data="{ help: false }" class="shrink-0">
    <button type="button" @click="help = true" class="h-9 rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white">Ayuda</button>
    <template x-teleport="body">
        <div x-show="help" x-cloak class="fixed inset-0 z-[90] flex items-center justify-center p-4" role="dialog" aria-modal="true" @keydown.escape.window="help = false">
            <div class="absolute inset-0 bg-slate-950/80" @click="help = false"></div>
            <div class="relative w-full max-w-lg rounded-xl border border-slate-700 bg-slate-900 p-5 shadow-xl">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h3 class="text-sm font-semibold text-white">{{ $guide['title'] }}</h3>
                    <button type="button" class="text-xs text-slate-400 hover:text-white" @click="help = false">Cerrar</button>
                </div>
                <h4 class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Para qué sirve</h4>
                <p class="mt-1 text-sm text-slate-300">{{ $guide['purpose'] }}</p>
                <h4 class="mt-3 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Cómo funciona</h4>
                <p class="mt-1 text-sm text-slate-300">{{ $guide['how'] }}</p>
                <h4 class="mt-3 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Qué debe hacer el usuario</h4>
                <p class="mt-1 text-sm text-slate-300">{{ $guide['do'] }}</p>
            </div>
        </div>
    </template>
</div>
