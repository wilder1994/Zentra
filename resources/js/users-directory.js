const fold = (text) => String(text || '')
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase();

/** Listado de usuarios: filtra la grilla al escribir, sin recargar ni taparla. */
export function usersDirectory() {
    return {
        q: '',
        role: '',
        draftRole: '',
        filtersOpen: false,
        visible: 0,
        total: 0,

        init() {
            this.total = this.rows().length;
            this.apply();
            this.fit();
            this._onResize = () => this.fit();
            window.addEventListener('resize', this._onResize);
        },

        destroy() {
            window.removeEventListener('resize', this._onResize);
        },

        rows() {
            return [...this.$root.querySelectorAll('[data-user-row]')];
        },

        tokens() {
            return fold(this.q).trim().split(/\s+/).filter(Boolean);
        },

        apply() {
            const tokens = this.tokens();
            let visible = 0;
            this.rows().forEach((row) => {
                const haystack = fold(row.getAttribute('data-search') || '');
                const ok = tokens.every((token) => haystack.includes(token))
                    && (this.role === '' || row.getAttribute('data-role') === this.role);
                row.classList.toggle('hidden', ! ok);
                if (ok) {
                    visible += 1;
                }
            });
            this.visible = visible;
            this.$nextTick(() => this.fit());
        },

        get filterCount() {
            return this.role === '' ? 0 : 1;
        },

        showFilters() {
            this.draftRole = this.role;
            this.filtersOpen = true;
        },

        applyFilters() {
            this.role = this.draftRole;
            this.filtersOpen = false;
            this.apply();
        },

        clearFilters() {
            this.draftRole = '';
        },

        fit() {
            const grid = this.$refs.grid;
            if (! grid) {
                return;
            }
            const top = grid.getBoundingClientRect().top;
            const max = Math.max(168, Math.floor(window.innerHeight - top - 16));
            grid.style.maxHeight = `${max}px`;
        },
    };
}
