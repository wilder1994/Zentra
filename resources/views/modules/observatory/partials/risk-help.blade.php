@php
    $guide = $guide ?? 'hub';
    $manual = match ($guide) {
        'motor' => [
            'title' => 'Motor de riesgos',
            'purpose' => 'Define cómo se calculan R comuna, R sede y R final, y cuándo se avisa.',
            'how' => 'α, β y γ parten 100. La vida media y K arman el decaimiento y la escala. Los umbrales pintan el semáforo de 0 a 100. El factor del folio cerrado nace en 100 %; si lo bajas, el aporte ya decaído se multiplica y el historial no se borra. Las fechas son la última y la próxima revisión. Cada banda tiene su protocolo. Con alertas activas, la sede avisa una vez al llegar a alto o crítico.',
            'do' => 'Cambia los valores, revisa el historial de abajo y pulsa Guardar.',
        ],
        'delitos' => [
            'title' => 'Catálogo de delitos',
            'purpose' => 'Califica el delito de la comuna: impacto por probabilidad.',
            'how' => 'Columnas: Nombre, Impacto 1–5, Probabilidad 1–5, Cruce 1–25, Peso 0–10, Nivel y Acciones. El peso es (cruce / 25) × 10 y entra a R comuna al cargar las cifras. La matriz 5×5 de abajo solo se consulta: crítico desde 20, alto desde 12, medio desde 6.',
            'do' => 'Edita la fila y pulsa Guardar. Si el delito ya tiene cifras, archívalo en lugar de eliminarlo.',
        ],
        'reportes' => [
            'title' => 'Catálogo de reportes',
            'purpose' => 'Califica el riesgo de la sede: impacto por urgencia.',
            'how' => 'Columnas: Nombre, Impacto 1–5, Urgencia 1–5, Cruce 1–25, Peso 0–10, Nivel y Acciones. El peso entra a R sede. La matriz 5×5 de abajo solo se consulta, con los mismos cortes.',
            'do' => 'Edita la fila y pulsa Guardar. No borres un tipo que ya tiene reportes.',
        ],
        'comunas' => [
            'title' => 'Delitos por comuna y veredas',
            'purpose' => 'Carga los casos del año que alimentan R comuna. No salen de los reportes de la sede.',
            'how' => 'Elige el año. Hay una tabla de las 22 comunas y otra de veredas. Cada una tiene buscador de columnas. Ocultar una columna no la borra al guardar.',
            'do' => 'Escribe los casos y pulsa Guardar. El mapa usa esas cifras.',
        ],
        'log' => [
            'title' => 'Log de reportes',
            'purpose' => 'Muestra el cruce, el decaimiento y el aporte que ya entra en R sede.',
            'how' => '20 reportes por página, del más reciente al más antiguo. El nivel del aporte está en 0–10: crítico desde 8, alto desde 4.8 y medio desde 2.4. No se compara con 30 / 60 / 80. Si el folio está cerrado y el factor es menor que 100 %, la columna dice «Cerrado · factor N%» y el aporte ya viene multiplicado.',
            'do' => 'Busca por número, instalación, comuna o tipo. Filtros acota instalación, tipo, banda del cruce, folio y fechas. Limpiar deja solo esta sección.',
        ],
        default => [
            'title' => 'Parametrización de riesgos',
            'purpose' => 'Reúne las cuatro pantallas con las que se arma el riesgo de la sede.',
            'how' => 'Motor define la fórmula y el semáforo. Catálogo y matriz califican delitos y reportes. Comunas carga los casos del año. Log muestra el aporte de cada reporte.',
            'do' => 'Abre la tarjeta que vas a revisar. La ayuda de esa pantalla explica sus campos.',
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
                    <h3 class="text-sm font-semibold text-white">{{ $manual['title'] }}</h3>
                    <button type="button" class="text-xs text-slate-400 hover:text-white" @click="help = false">Cerrar</button>
                </div>
                <h4 class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Para qué sirve</h4>
                <p class="mt-1 text-sm text-slate-300">{{ $manual['purpose'] }}</p>
                <h4 class="mt-3 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Cómo funciona</h4>
                <p class="mt-1 text-sm text-slate-300">{{ $manual['how'] }}</p>
                <h4 class="mt-3 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Qué debe hacer el usuario</h4>
                <p class="mt-1 text-sm text-slate-300">{{ $manual['do'] }}</p>
            </div>
        </div>
    </template>
</div>
