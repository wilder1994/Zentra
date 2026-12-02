@php $parameters = $parameters ?? null; $canEdit = $canEdit ?? false; @endphp
@if ($parameters)
    @php
        $audits = $riskAudits ?? collect();
        $places = [];
        foreach ($crimeComunas ?? [] as $place) {
            $places[$place['code']] = $place['name'];
        }
        foreach ($crimeVeredas ?? [] as $place) {
            $places[$place['code']] = $place['name'];
        }
        $crimeNames = [];
        foreach ($crimeTypes ?? [] as $type) {
            $crimeNames[(int) $type->id] = (string) $type->name;
        }
        $describe = app(\App\Support\Observatory\DescribeRiskAudit::class);
    @endphp
    <div class="mb-3 flex justify-end" x-data="{ history: false }">
        <button type="button" class="text-sm text-slate-300 hover:text-white" @click="history = true">Historial</button>
        <template x-teleport="body">
            <div x-show="history" x-cloak class="fixed inset-0 z-[90] flex items-center justify-center p-4" role="dialog" aria-modal="true" @keydown.escape.window="history = false">
                <div class="absolute inset-0 bg-slate-950/80" @click="history = false"></div>
                <div class="relative flex max-h-[70vh] w-full max-w-2xl flex-col rounded-xl border border-slate-700 bg-slate-900 p-5 shadow-xl">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <h3 class="text-sm font-semibold text-white">Historial de cambios</h3>
                        <button type="button" class="text-xs text-slate-400 hover:text-white" @click="history = false">Cerrar</button>
                    </div>
                    <p class="text-[11px] text-slate-500">Parámetros, catálogos 5×5 y cifras delictivas de esta empresa.</p>
                    <div class="mt-3 min-h-0 flex-1 overflow-y-auto">
                        @if ($audits->isEmpty())
                            <p class="text-xs text-slate-500">Todavía no hay cambios registrados.</p>
                        @else
                            <ul class="space-y-3 text-xs text-slate-300">
                                @foreach ($audits as $audit)
                                    <li>
                                        <span class="text-slate-500">{{ $audit->created_at?->format('d/m/Y H:i') }}</span>
                                        · {{ $audit->user->name ?? 'Sistema' }}
                                        · {{ $audit->scopeLabel() }}
                                        @foreach ($describe->lines($audit, $places, $crimeNames) as $line)
                                            @if ($line['kind'] === 'color')
                                                <span class="mt-0.5 flex items-center gap-1.5 text-[11px] text-slate-400">
                                                    {{ $line['text'] }}:
                                                    <span class="inline-block h-3 w-3 rounded-sm border border-slate-600" style="background: {{ $line['from'] }}"></span>
                                                    →
                                                    <span class="inline-block h-3 w-3 rounded-sm border border-slate-600" style="background: {{ $line['to'] }}"></span>
                                                </span>
                                            @else
                                                <span class="mt-0.5 block text-[11px] text-slate-400">{{ $line['text'] }}</span>
                                            @endif
                                        @endforeach
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </div>
        </template>
    </div>
    <form method="POST" action="{{ route('company.observatory.risk.update') }}"
          x-data="{
            alpha: {{ (int) $parameters->alpha_percent }},
            gamma: {{ (int) $parameters->gamma_percent }},
            days: {{ (int) $parameters->half_life_days }},
            points: {{ (int) $parameters->report_points_for_full }},
            low: {{ (int) $parameters->threshold_low }},
            mid: {{ (int) $parameters->threshold_medium }},
            high: {{ (int) $parameters->threshold_high }},
            crit: {{ (int) $parameters->threshold_critical }},
            beta() { return Math.max(0, 100 - Number(this.alpha || 0)); },
            lambda() { return (Math.log(2) / Math.max(1, Number(this.days || 1))).toFixed(4); },
            scale() { return (100 / Math.max(1, Number(this.points || 1))).toFixed(2); }
          }">
        @csrf
        @method('PUT')
        <div class="overflow-x-auto rounded-xl border border-indigo-900/60">
            <table class="risk-sheet min-w-[64rem]">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Ajuste</th>
                        <th class="num">Valor</th>
                        <th>Unidad</th>
                        <th class="num">Valor interno</th>
                        <th>Explicación</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="tone-indigo">
                        <td class="pad font-mono text-[11px]">ALPHA_COMUNA</td>
                        <td class="pad">Importancia del entorno (delitos de la comuna)</td>
                        <td><input type="number" name="alpha_percent" min="0" max="100" x-model.number="alpha" @disabled(! $canEdit) class="cell-input num"></td>
                        <td class="pad">% (porcentaje)</td>
                        <td class="pad num" x-text="(alpha / 100).toFixed(2)"></td>
                        <td class="pad text-slate-400">Cuánto pesa la comuna frente a los reportes de la sede.</td>
                    </tr>
                    <tr class="tone-indigo">
                        <td class="pad font-mono text-[11px]">BETA_INST</td>
                        <td class="pad">Importancia de los reportes internos de la sede</td>
                        <td class="pad num" x-text="beta()"></td>
                        <td class="pad">% (automático)</td>
                        <td class="pad num" x-text="(beta() / 100).toFixed(2)"></td>
                        <td class="pad text-slate-400">Lo que falta para completar el 100% con la comuna.</td>
                    </tr>
                    <tr class="tone-amber">
                        <td class="pad font-mono text-[11px]">GAMMA_INTER</td>
                        <td class="pad">Bono si coinciden comuna y reportes activos</td>
                        <td><input type="number" name="gamma_percent" min="0" max="100" x-model.number="gamma" @disabled(! $canEdit) class="cell-input num"></td>
                        <td class="pad">% (bono)</td>
                        <td class="pad num" x-text="(gamma / 100).toFixed(2)"></td>
                        <td class="pad text-slate-400">Suma extra cuando la comuna y la sede están altas a la vez.</td>
                    </tr>
                    <tr class="tone-sky">
                        <td class="pad font-mono text-[11px]">LAMBDA_DECAY</td>
                        <td class="pad">Días para que un reporte pierda la mitad de su peso</td>
                        <td><input type="number" name="half_life_days" min="1" max="3650" x-model.number="days" @disabled(! $canEdit) class="cell-input num"></td>
                        <td class="pad">Días</td>
                        <td class="pad num" x-text="lambda()"></td>
                        <td class="pad text-slate-400">A los días indicados, el reporte vale la mitad.</td>
                    </tr>
                    <tr class="tone-emerald">
                        <td class="pad font-mono text-[11px]">K_ESCALA_REP</td>
                        <td class="pad">Puntos acumulados para llegar al 100% de alerta</td>
                        <td><input type="number" name="report_points_for_full" min="1" max="10000" x-model.number="points" @disabled(! $canEdit) class="cell-input num"></td>
                        <td class="pad">Puntos</td>
                        <td class="pad num" x-text="scale()"></td>
                        <td class="pad text-slate-400">Con esos puntos la sede llega a 100.</td>
                    </tr>
                    @foreach ([
                        ['UMBRAL_BAJO', 'threshold_low', 'color_low', 'low', 'Puntaje inicial semáforo verde (bajo)', 'De aquí hasta el medio: riesgo aceptable.'],
                        ['UMBRAL_MEDIO', 'threshold_medium', 'color_medium', 'mid', 'Puntaje mínimo semáforo amarillo (medio)', 'Desde aquí: precaución.'],
                        ['UMBRAL_ALTO', 'threshold_high', 'color_high', 'high', 'Puntaje mínimo semáforo naranja (alto)', 'Desde aquí: intervención operativa.'],
                        ['UMBRAL_CRITICO', 'threshold_critical', 'color_critical', 'crit', 'Puntaje mínimo semáforo rojo (crítico)', 'Desde aquí: emergencia.'],
                    ] as [$code, $name, $color, $model, $label, $help])
                        <tr>
                            <td class="pad font-mono text-[11px]" style="box-shadow: inset 3px 0 0 {{ $parameters->{$color} }}; color: {{ $parameters->{$color} }}">{{ $code }}</td>
                            <td class="pad">
                                <span class="inline-flex items-center gap-2">
                                    <input type="color" name="{{ $color }}" value="{{ $parameters->{$color} }}" @disabled(! $canEdit) class="risk-swatch" title="Color de {{ $code }}">
                                    {{ $label }}
                                </span>
                            </td>
                            <td><input type="number" name="{{ $name }}" min="0" max="100" x-model.number="{{ $model }}" @disabled(! $canEdit) class="cell-input num"></td>
                            <td class="pad">Puntos (0–100)</td>
                            <td class="pad num" x-text="{{ $model }}"></td>
                            <td class="pad text-slate-400">{{ $help }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td class="pad font-mono text-[11px]">ALERTAS</td>
                        <td class="pad">Avisar cuando una sede sube a alto o crítico</td>
                        <td class="pad">
                            <input type="hidden" name="alerts_enabled" value="0" @disabled(! $canEdit)>
                            <input type="checkbox" name="alerts_enabled" value="1" @checked($parameters->alertsEnabled()) @disabled(! $canEdit) class="rounded border-slate-600 text-indigo-500">
                        </td>
                        <td class="pad">Interruptor</td>
                        <td class="pad num">{{ $parameters->alertsEnabled() ? '1' : '0' }}</td>
                        <td class="pad text-slate-400">Apagado no borra alertas. Al encender de nuevo no avisa cambios que ocurrieron mientras estaba pausado.</td>
                    </tr>
                    <tr class="tone-rose">
                        <td class="pad font-mono text-[11px]">FACTOR_CIERRE</td>
                        <td class="pad">Peso que conserva un reporte cuando su folio ya está cerrado</td>
                        <td><input type="number" name="closed_report_percent" min="0" max="100" value="{{ (int) round($parameters->closedReportFactor() * 100) }}" @disabled(! $canEdit) class="cell-input num"></td>
                        <td class="pad">% del aporte</td>
                        <td class="pad num">{{ number_format($parameters->closedReportFactor(), 2) }}</td>
                        <td class="pad text-slate-400">100% no cambia el cálculo. Un valor menor atenúa el aporte ya decaído, sin borrar el historial.</td>
                    </tr>
                    <tr>
                        <td class="pad font-mono text-[11px]">REVISION</td>
                        <td class="pad">Última revisión del modelo</td>
                        <td><input type="date" name="last_reviewed_on" value="{{ $parameters->last_reviewed_on?->toDateString() }}" @disabled(! $canEdit) class="cell-input"></td>
                        <td class="pad">Fecha</td>
                        <td class="pad num">{{ $parameters->last_reviewed_on?->format('d/m/Y') ?? '—' }}</td>
                        <td class="pad text-slate-400">Cuándo se revisó por última vez este modelo de riesgos.</td>
                    </tr>
                    <tr>
                        <td class="pad font-mono text-[11px]">PROXIMA</td>
                        <td class="pad">Próxima revisión del modelo</td>
                        <td><input type="date" name="next_review_on" value="{{ $parameters->next_review_on?->toDateString() }}" @disabled(! $canEdit) class="cell-input"></td>
                        <td class="pad">Fecha</td>
                        <td class="pad num">{{ $parameters->next_review_on?->format('d/m/Y') ?? '—' }}</td>
                        <td class="pad text-slate-400">Fecha prevista para volver a revisar parámetros, matriz y cifras.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="mt-3 overflow-x-auto rounded-xl border border-indigo-900/60">
            <table class="risk-sheet min-w-[64rem]">
                <thead>
                    <tr>
                        <th>Banda</th>
                        <th>Protocolo operativo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ([
                        ['treatment_inferior', 'INFERIOR', 'Banda inferior opcional'],
                        ['treatment_low', 'BAJO', 'Bajo'],
                        ['treatment_medium', 'MEDIO', 'Medio'],
                        ['treatment_high', 'ALTO', 'Alto'],
                        ['treatment_critical', 'CRITICO', 'Crítico'],
                    ] as [$name, $band, $label])
                        <tr>
                            <td class="pad" style="{{ $parameters->bandStyle($band) }}">{{ $label }}</td>
                            <td><textarea name="{{ $name }}" maxlength="500" rows="2" @disabled(! $canEdit) class="cell-input">{{ $parameters->{$name} }}</textarea></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($canEdit)
            <div class="mt-3 flex justify-end">
                <button type="submit" class="h-9 rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white">Guardar parámetros</button>
            </div>
        @endif
    </form>
@endif
