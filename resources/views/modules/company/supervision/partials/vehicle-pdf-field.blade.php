<div class="space-y-1"
    x-data="{
        dragging: false,
        hovered: false,
        fileName: '',
        error: '',
        take(file) {
            if (!file) return;
            if (file.type !== 'application/pdf' && !/\.pdf$/i.test(file.name || '')) { this.clear(); this.error = 'Solo se permiten archivos PDF.'; return; }
            if (file.size > 5 * 1024 * 1024) { this.clear(); this.error = 'El PDF no puede superar 5 MB.'; return; }
            const dt = new DataTransfer();
            dt.items.add(file);
            this.$refs.file.files = dt.files;
            this.fileName = file.name;
            this.error = '';
        },
        clear() { this.$refs.file.value = ''; this.fileName = ''; this.error = ''; },
        onPaste(event) {
            if (!(this.hovered || this.$root.contains(document.activeElement))) return;
            const file = event.clipboardData?.files?.[0];
            if (!file) return;
            event.preventDefault();
            this.take(file);
        },
    }"
    @mouseenter="hovered = true"
    @mouseleave="hovered = false"
    @paste.window="onPaste($event)">
    <span class="block text-xs text-slate-400">PDF {{ $label }} (obligatorio si cambia la fecha)</span>
    <input x-ref="file" type="file" name="{{ $name }}" accept="application/pdf" class="hidden" @change="take($event.target.files[0])">
    <div tabindex="0" role="button"
        @click="$refs.file.click()"
        @keydown.enter.prevent="$refs.file.click()"
        @keydown.space.prevent="$refs.file.click()"
        @dragover.prevent="dragging = true"
        @dragleave.prevent="dragging = false"
        @drop.prevent="dragging = false; take($event.dataTransfer?.files?.[0])"
        :class="dragging ? 'border-indigo-400 bg-indigo-950/30' : 'border-slate-600 bg-slate-950/80 hover:border-slate-500'"
        class="cursor-pointer rounded-lg border-2 border-dashed px-3 py-2 text-center outline-none focus:ring-1 focus:ring-indigo-500/40">
        <p x-show="!fileName" class="text-xs text-slate-200">Seleccione, arrastre o pegue el PDF</p>
        <div x-show="fileName" x-cloak class="flex items-center justify-center gap-3">
            <p class="text-xs text-emerald-300 truncate" x-text="fileName"></p>
            <button type="button" @click.stop="clear()" class="text-xs text-slate-400 hover:text-white">Quitar</button>
        </div>
    </div>
    <p x-show="error" x-text="error" x-cloak class="text-xs text-red-300"></p>
</div>
