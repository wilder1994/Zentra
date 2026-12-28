/** Registro de vehículos: busca y filtra la grilla sin recargar, y limita el alto al viewport. */
export function fleetRegistry() {
    return {
        q: '',
        filtersOpen: false,
        type: '',
        owner: '',
        state: '',
        model: '',
        cc: '',
        from: '',
        to: '',
        draftType: '',
        draftOwner: '',
        draftState: '',
        draftModel: '',
        draftCc: '',
        draftFrom: '',
        draftTo: '',
        visible: 0,
        total: 0,
        menu: null,
        menuStyle: '',
        createOpen: false,
        editOpen: false,
        historyOpen: false,
        historyLoading: false,
        historyHtml: '',
        historyError: '',
        helpOpen: false,
        confirmOpen: false,
        confirmTitle: '',
        confirmText: '',
        confirmAction: '',
        confirmMethod: 'POST',
        form: {},
        editUrl: '',
        editId: 0,
        owners: [],
        ownerQuery: '',
        ownerOpen: false,
        ownerActive: 0,

        boot(config) {
            this.createOpen = Boolean(config.createOpen);
            this.editOpen = Boolean(config.editOpen);
            this.form = config.form || {};
            this.editUrl = config.editUrl || '';
            this.editId = Number(config.editId || 0);
            this.owners = Array.isArray(config.owners) ? config.owners : [];
            this.syncOwnerQuery();
        },

        get ownerMatches() {
            const tokens = this.fold(this.ownerQuery).trim().split(/\s+/).filter(Boolean);
            return this.owners.filter((owner) => {
                if (tokens.length === 0) {
                    return true;
                }
                const haystack = this.fold([owner.name, owner.username, owner.document_number].filter(Boolean).join(' '));

                return tokens.every((token) => haystack.includes(token));
            }).slice(0, 40);
        },

        openOwnerList() {
            this.ownerOpen = true;
            this.ownerActive = 0;
        },

        moveOwner(step) {
            this.openOwnerList();
            const n = this.ownerMatches.length;
            if (n > 0) {
                this.ownerActive = (this.ownerActive + step + n) % n;
            }
        },

        pickOwner(owner) {
            if (! owner) {
                return;
            }
            this.form.owner_id = String(owner.id);
            this.ownerQuery = owner.name;
            this.ownerOpen = false;
        },

        syncOwnerQuery() {
            const current = this.owners.find((owner) => String(owner.id) === String(this.form.owner_id || ''));
            this.ownerQuery = current ? current.name : '';
            this.ownerOpen = false;
            this.ownerActive = 0;
        },

        init() {
            this.total = this.$root.querySelectorAll('[data-fleet-row]').length;
            this.apply();
            this.fit();
            this._onResize = () => {
                this.menu = null;
                this.fit();
            };
            window.addEventListener('resize', this._onResize);
            this._observer = new ResizeObserver(() => this.fit());
            this._observer.observe(document.documentElement);
        },

        destroy() {
            window.removeEventListener('resize', this._onResize);
            this._observer?.disconnect();
        },

        fold(value) {
            return String(value ?? '')
                .normalize('NFD')
                .replace(/\p{Diacritic}/gu, '')
                .toLowerCase();
        },

        apply() {
            const tokens = this.fold(this.q).trim().split(/\s+/).filter(Boolean);
            let visible = 0;
            this.$root.querySelectorAll('[data-fleet-row]').forEach((row) => {
                const haystack = this.fold(row.getAttribute('data-search') || '');
                const model = this.fold(row.getAttribute('data-model') || '');
                const cc = String(row.getAttribute('data-cc') || '');
                const soat = row.getAttribute('data-soat') || '';
                const review = row.getAttribute('data-review') || '';
                const inRange = (value) => value !== '' && value >= this.from && value <= this.to;
                const ok = tokens.every((token) => haystack.includes(token))
                    && (this.type === '' || row.getAttribute('data-type') === this.type)
                    && (this.owner === '' || row.getAttribute('data-owner') === this.owner)
                    && (this.state === '' || row.getAttribute('data-state') === this.state)
                    && (this.model === '' || model.includes(this.fold(this.model)))
                    && (this.cc === '' || cc === String(this.cc).trim())
                    && (this.from === '' || inRange(soat) || inRange(review));
                row.classList.toggle('hidden', ! ok);
                if (ok) {
                    visible += 1;
                }
            });
            this.visible = visible;
            this.menu = null;
            this.$nextTick(() => this.fit());
        },

        get filterCount() {
            return [this.type, this.owner, this.state, this.model, this.cc, this.from].filter((value) => value !== '').length;
        },

        showFilters() {
            this.draftType = this.type;
            this.draftOwner = this.owner;
            this.draftState = this.state;
            this.draftModel = this.model;
            this.draftCc = this.cc;
            this.draftFrom = this.from;
            this.draftTo = this.to;
            this.filtersOpen = true;
            this.$dispatch('fleet-period-sync', { from: this.from, to: this.to });
        },

        setDraftPeriod(detail) {
            this.draftFrom = detail?.from || '';
            this.draftTo = detail?.to || detail?.from || '';
        },

        applyFilters() {
            this.type = this.draftType;
            this.owner = this.draftOwner;
            this.state = this.draftState;
            this.model = this.draftModel.trim();
            this.cc = String(this.draftCc ?? '').trim();
            this.from = this.draftFrom;
            this.to = this.draftTo || this.draftFrom;
            this.filtersOpen = false;
            this.apply();
        },

        clearFilters() {
            this.draftType = '';
            this.draftOwner = '';
            this.draftState = '';
            this.draftModel = '';
            this.draftCc = '';
            this.draftFrom = '';
            this.draftTo = '';
            this.$dispatch('fleet-period-reset');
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

        openCreate() {
            this.form = {
                plate: '',
                brand: '',
                line: '',
                model: '',
                type: '',
                displacement_cc: '',
                owner_type: 'company',
                owner_id: '',
                soat_expires_at: '',
                technical_review_expires_at: '',
            };
            this.createOpen = true;
            this.syncOwnerQuery();
        },

        openEdit(vehicle) {
            this.form = vehicle;
            this.editId = vehicle.id;
            this.editUrl = vehicle.update_url;
            this.editOpen = true;
            this.menu = null;
            this.syncOwnerQuery();
        },

        async openHistory(url) {
            this.menu = null;
            this.historyOpen = true;
            this.historyLoading = true;
            this.historyError = '';
            this.historyHtml = '';
            try {
                const res = await fetch(url, {
                    headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (! res.ok) {
                    throw new Error('No se pudo cargar el historial.');
                }
                this.historyHtml = await res.text();
            } catch (error) {
                this.historyError = error?.message || 'Error al cargar.';
            } finally {
                this.historyLoading = false;
            }
        },

        ask(title, text, action, method) {
            this.menu = null;
            this.confirmTitle = title;
            this.confirmText = text;
            this.confirmAction = action;
            this.confirmMethod = method || 'POST';
            this.confirmOpen = true;
        },

        openMenu(vehicle, event) {
            if (this.menu?.id === vehicle.id) {
                this.menu = null;
                return;
            }
            const rect = event.currentTarget.getBoundingClientRect();
            const width = 168;
            const left = Math.min(window.innerWidth - width - 8, Math.max(8, rect.right - width));
            this.menu = vehicle;
            this.menuStyle = `top:${Math.round(rect.bottom + 4)}px;left:${Math.round(left)}px`;
            this.$nextTick(() => {
                const panel = document.querySelector('[data-fleet-menu]');
                if (! panel) {
                    return;
                }
                const height = panel.getBoundingClientRect().height;
                let top = rect.bottom + 4;
                if (top + height > window.innerHeight - 8) {
                    top = Math.max(8, rect.top - height - 4);
                }
                this.menuStyle = `top:${Math.round(top)}px;left:${Math.round(left)}px`;
            });
        },
    };
}
