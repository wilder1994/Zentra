@php
    $level = fn (string $band): string => $band === 'CRITICO' ? 'CRÍTICO' : $band;
    $control = 'h-9 rounded-lg border border-slate-700 bg-slate-950 px-3 text-sm text-white';
    $q = (string) request('q', '');
    $filters = request()->only(['installation_id', 'observatory_report_type_id', 'cell_band', 'folio', 'from', 'to']);
    $clearUrl = route('company.observatory.types.index', ['seccion' => 'log']);
@endphp
<div class="mb-3 flex flex-wrap items-center gap-2" x-data="{ filters: false }">
    <form method="GET" action="{{ route('company.observatory.types.index') }}" class="flex min-w-[16rem] flex-1 items-center gap-2">
        <input type="hidden" name="seccion" value="log">
        @foreach ($filters as $name => $value)
            @if ($value !== null && $value !== '')
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endif
        @endforeach
        <input type="search" name="q" value="{{ $q }}" placeholder="Reporte, instalación, comuna o tipo" class="{{ $control }} w-full">
    </form>
    <button type="button" @click="filters = true" class="{{ $control }}">Filtros</button>
    <a href="{{ $clearUrl }}" class="{{ $control }} inline-flex items-center">Limpiar</a>
    <template x-teleport="body">
        <div x-show="filters" x-cloak class="fixed inset-0 z-[90] flex items-center justify-center p-4" role="dialog" aria-modal="true" @keydown.escape.window="filters = false">
            <div class="absolute inset-0 bg-slate-950/80" @click="filters = false"></div>
            <form method="GET" action="{{ route('company.observatory.types.index') }}" class="relative w-full max-w-lg rounded-xl border border-slate-700 bg-slate-900 p-5 shadow-xl">
                <input type="hidden" name="seccion" value="log">
                <input type="hidden" name="q" value="{{ $q }}">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h3 class="text-sm font-semibold text-white">Filtros del log</h3>
                    <button type="button" class="text-xs text-slate-400 hover:text-white" @click="filters = false">Cerrar</button>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block text-[11px] text-slate-500">Instalación
                        <select name="installation_id" class="{{ $control }} mt-1 w-full">
                            <option value="">Todas</option>
                            @foreach ($logSites ?? [] as $site)
                                <option value="{{ $site->id }}" @selected((string) request('installation_id') === (string) $site->id)>{{ $site->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-[11px] text-slate-500">Tipo de reporte
                        <select name="observatory_report_type_id" class="{{ $control }} mt-1 w-full">
                            <option value="">Todos</option>
                            @foreach ($types ?? [] as $type)
                                <option value="{{ $type->id }}" @selected((string) request('observatory_report_type_id') === (string) $type->id)>{{ $type->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-[11px] text-slate-500">Banda del cruce
                        <select name="cell_band" class="{{ $control }} mt-1 w-full">
                            <option value="">Todas</option>
                            @foreach (['BAJO' => 'Bajo', 'MEDIO' => 'Medio', 'ALTO' => 'Alto', 'CRITICO' => 'Crítico'] as $value => $label)
                                <option value="{{ $value }}" @selected(request('cell_band') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-[11px] text-slate-500">Folio
                        <select name="folio" class="{{ $control }} mt-1 w-full">
                            <option value="">Todos</option>
                            <option value="abierto" @selected(request('folio') === 'abierto')>Abierto</option>
                            <option value="cerrado" @selected(request('folio') === 'cerrado')>Cerrado</option>
                        </select>
                    </label>
                    <label class="block text-[11px] text-slate-500">Desde
                        <input type="date" name="from" value="{{ request('from') }}" class="{{ $control }} mt-1 w-full">
                    </label>
                    <label class="block text-[11px] text-slate-500">Hasta
                        <input type="date" name="to" value="{{ request('to') }}" class="{{ $control }} mt-1 w-full">
                    </label>
                </div>
                <button type="submit" class="{{ $control }} mt-4">Aplicar</button>
            </form>
        </div>
    </template>
</div>
<p class="mb-2 text-[11px] text-slate-500">{{ $reportLog->total() }} reportes. 20 por página.</p>
<div class="overflow-x-auto rounded-xl border border-sky-900/50">
    <table class="risk-sheet risk-sheet-sky min-w-[72rem]">
        <thead>
            <tr>
                <th>Reporte</th>
                <th>Instalación</th>
                <th>Endógeno</th>
                <th>Cruce 5×5</th>
                <th class="num">1–25</th>
                <th>Nivel del cruce</th>
                <th class="num">Días</th>
                <th class="num">Sr 0–10</th>
                <th class="num">Decaimiento</th>
                <th class="num">Aporte 0–10</th>
                <th>Folio</th>
                <th>Nivel del aporte</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($reportLog as $row)
                <tr>
                    <td class="pad font-mono">R-{{ $row['id'] }}</td>
                    <td class="pad">{{ $row['site'] }}</td>
                    <td class="pad">{{ $row['type'] }}</td>
                    <td class="pad num">{{ $row['cruce'] }}</td>
                    <td class="pad num">{{ (int) $row['score'] }}</td>
                    <td class="pad ctr" style="{{ $parameters->bandStyle($row['cell_band']) }}">{{ $level($row['cell_band']) }}</td>
                    <td class="pad num">{{ $row['days'] }}</td>
                    <td class="pad num">{{ number_format((float) $row['severity'], 1) }}</td>
                    <td class="pad num">{{ number_format((float) $row['decay'], 3) }}</td>
                    <td class="pad num">{{ number_format((float) $row['aporte'], 2) }}</td>
                    <td class="pad">
                        @if (! empty($row['folio_closed']) && (float) $row['closed_factor'] < 1)
                            Cerrado · factor {{ (int) round((float) $row['closed_factor'] * 100) }}%
                        @elseif (! empty($row['folio_closed']))
                            Cerrado
                        @else
                            Abierto
                        @endif
                    </td>
                    <td class="pad ctr" style="{{ $parameters->bandStyle($row['aporte_band']) }}">{{ $level($row['aporte_band']) }}</td>
                </tr>
            @empty
                <tr><td colspan="12" class="pad text-slate-500">Todavía no hay reportes.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-3">{{ $reportLog->links() }}</div>
<p class="mt-2 text-[11px] text-slate-500">El nivel del aporte usa la escala 0–10 (bajo &lt; 2.4, medio &lt; 4.8, alto &lt; 8, crítico desde 8). No se compara con los umbrales 30 / 60 / 80 de R final. Si el folio está cerrado y el factor es menor que 100 %, el aporte ya está multiplicado por ese factor y es el que entra en R sede.</p>
