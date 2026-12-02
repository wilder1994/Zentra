@php
    $level = fn (string $band): string => $band === 'CRITICO' ? 'CRÍTICO' : $band;
@endphp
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
