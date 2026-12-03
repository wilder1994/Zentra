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
    $scores = [];
    foreach ($chances as $row => $chance) {
        foreach (array_keys($impacts) as $column) {
            $score = $row * $column;
            $band = \App\Support\Observatory\RiskMath::cellBand($score);
            $scores[$band][$score] = $score;
        }
    }
    foreach ($scores as $band => $values) {
        ksort($values);
        $scores[$band] = $values;
    }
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
    <div class="mt-3 flex flex-wrap items-center gap-2">
        @foreach (['BAJO', 'MEDIO', 'ALTO', 'CRITICO'] as $band)
            <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[10px] font-semibold" style="{{ $parameters->bandStyle($band) }}">
                {{ $label($band) }}
                <span class="font-normal opacity-90">{{ implode(' · ', $scores[$band] ?? []) }}</span>
            </span>
        @endforeach
    </div>
    <p class="mt-2 text-[11px] leading-relaxed text-slate-400">
        Cada celda es <strong class="text-slate-200">1–5 × 1–5</strong>. Por eso el número salta (de 16 a 20 no hay 17, 18 ni 19: 4×4 = 16 y 4×5 = 20).
        No es el semáforo de R final, que sí es continuo de 0 a 100 con los umbrales de Ajustes.
    </p>
</div>
