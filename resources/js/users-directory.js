const fold = (text) => String(text || '')
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase();

/** Listado de usuarios: combobox que filtra al escribir por cualquier valor, sin recargar. */
export function usersDirectory() {
    return {
        q: '',
        open: false,
        active: 0,
        visible: 0,
        total: 0,
        matches: [],

        init() {
            this.total = this.rows().length;
            this.apply();
        },

        rows() {
            return [...this.$root.querySelectorAll('[data-user-row]')];
        },

        tokens() {
            return fold(this.q).trim().split(/\s+/).filter(Boolean);
        },

        rowMatches(row, tokens) {
            if (tokens.length === 0) {
                return true;
            }
            const haystack = fold(row.getAttribute('data-search') || '');

            return tokens.every((token) => haystack.includes(token));
        },

        apply() {
            const tokens = this.tokens();
            const matches = [];
            let visible = 0;
            this.rows().forEach((row) => {
                const ok = this.rowMatches(row, tokens);
                row.classList.toggle('hidden', ! ok);
                if (ok) {
                    visible += 1;
                    matches.push({
                        id: row.getAttribute('data-id') || '',
                        label: row.getAttribute('data-label') || '',
                        hint: row.getAttribute('data-hint') || '',
                        url: row.getAttribute('data-url') || '',
                    });
                }
            });
            this.visible = visible;
            this.matches = matches.slice(0, 40);
            this.active = 0;
            this.open = this.q.trim() !== '';
        },

        move(step) {
            if (! this.open) {
                this.open = this.q.trim() !== '';
                return;
            }
            const n = this.matches.length;
            if (n > 0) {
                this.active = (this.active + step + n) % n;
            }
        },

        enter() {
            if (this.open && this.matches[this.active]) {
                this.pick(this.matches[this.active]);
            }
        },

        pick(row) {
            if (row?.url) {
                window.location.href = row.url;
            }
        },
    };
}
