@php
    $axis = $axis ?? 'Probabilidad';
    $impacts = [
        1 => '1 · Insignificante',
        2 => '2 · Menor',
        3 => '3 · Moderado',
        4 => '4 · Mayor',
        5 => '5 · Catastrófico',
    ];
    $chances = [
        5 => '5 · Casi segura',
        4 => '4 · Probable',
        3 => '3 · Posible',
        2 => '2 · Improbable',
        1 => '1 · Rara',
    ];
    $label = fn (string $band): string => $band === 'CRITICO' ? 'CRÍTICO' : $band;
@endphp
<div class="overflow-x-auto">
    <table class="risk-matrix">
        <thead>
            <tr class="text-slate-300">
                <th class="border border-slate-700 px-2 py-1">{{ $axis }} \ Impacto</th>
                @foreach ($impacts as $title)
                    <th class="border border-slate-700 px-2 py-1 font-medium">{{ $title }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($chances as $row => $chance)
                <tr>
                    <th class="border border-slate-700 px-2 py-1 text-left text-slate-200">{{ $chance }}</th>
                    @foreach (array_keys($impacts) as $column)
                        @php
                            $score = $row * $column;
                            $level = \App\Support\Observatory\RiskMath::cellBand($score);
                        @endphp
                        <td class="border border-slate-800 px-1 py-1 text-center tabular-nums" style="{{ $parameters->bandStyle($level) }}">
                            <span class="block font-semibold">{{ $score }}</span>
                            <span class="block text-[10px]">{{ $label($level) }}</span>
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="mt-2 text-[11px] text-slate-500">Cruce 1–25. BAJO 1–5 · MEDIO 6–10 · ALTO 12–16 · CRÍTICO 20–25. El semáforo de R final sigue en 0–100.</p>
</div>
