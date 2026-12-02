<div
    x-show="lifeOpen"
    x-cloak
    class="fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/80 p-4"
    role="dialog"
    aria-modal="true"
>
    <form method="POST" :action="lifeUrl" class="w-full max-w-md rounded-xl border border-slate-700 bg-slate-900 p-5 shadow-xl" @click.outside="lifeOpen = false">
        @csrf
        <div class="mb-3 flex items-center justify-between gap-3">
            <h5 class="text-sm font-semibold text-white" x-text="lifeMode === 'archive' ? 'Archivar' : 'Desarchivar'"></h5>
            <button type="button" class="text-xs text-slate-400 hover:text-white" @click="lifeOpen = false">Cerrar</button>
        </div>
        <p class="text-sm text-slate-300" x-text="lifeName"></p>
        <p x-show="lifeMode === 'archive' && lifeAssigned" x-cloak class="mt-2 text-sm text-amber-200">Este empleado quedará archivado y se le quitarán todas las asignaciones.</p>
        <p x-show="lifeMode !== 'archive'" x-cloak class="mt-2 text-sm text-slate-400">Quedará activo. El acceso sigue apagado.</p>
        <label class="mt-3 block text-[11px] text-slate-500">
            Observación
            <textarea name="observations" required maxlength="2000" rows="3" class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white" placeholder="Por qué haces este cambio"></textarea>
        </label>
        <button type="submit" class="mt-3 w-full rounded-lg px-3 py-2 text-xs font-semibold text-white" :class="lifeMode === 'archive' ? 'bg-rose-700 hover:bg-rose-600' : 'bg-emerald-700 hover:bg-emerald-600'" x-text="lifeMode === 'archive' ? 'Archivar' : 'Desarchivar'"></button>
    </form>
</div>
