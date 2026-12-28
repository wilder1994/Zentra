<div class="space-y-3">
    <p class="text-xs text-slate-500">Turnos de {{ $vehicle->plate }}</p>
    @forelse ($shifts as $shift)
        <article class="rounded-lg border border-slate-800 bg-slate-950/50 px-3 py-2">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <p class="text-xs font-semibold text-slate-200">{{ $shift->user?->name ?: 'Supervisor' }}</p>
                <time class="text-[10px] text-slate-500 tabular-nums">{{ $shift->started_at?->format('d/m/Y H:i') ?? '—' }}</time>
            </div>
            <p class="mt-1 text-xs text-slate-400">
                {{ $shift->status === \App\Enums\SupervisorShiftStatus::Open ? 'Abierto' : 'Cerrado' }}
                · {{ $shift->km_start ?? '—' }} km
                @if ($shift->km_end)
                    → {{ $shift->km_end }} km
                @endif
            </p>
        </article>
    @empty
        <p class="py-8 text-center text-sm text-slate-500">Este vehículo aún no tiene turnos.</p>
    @endforelse
</div>
