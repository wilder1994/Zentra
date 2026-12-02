<x-company-layout :title="$employee->fullName()">
    <x-slot:actions>
        <x-ui.button variant="secondary" :href="route('company.employees.index')" size="sm">← Empleados</x-ui.button>
    </x-slot:actions>

    @php
        $fact = fn (?string $value) => filled($value) ? $value : '—';
        $day = fn ($carbon) => $carbon?->format('d/m/Y') ?? '—';
        $codeName = function (?string $name, ?string $code) {
            if (! filled($name) && ! filled($code)) {
                return '—';
            }

            return filled($code) ? $name.' · '.$code : $name;
        };
        $issuePlace = trim(implode(' · ', array_filter([
            $employee->document_issue_department,
            $employee->document_issue_city,
        ])));
        $birthPlace = trim(implode(' · ', array_filter([
            $employee->birth_department,
            $employee->birth_city,
        ])));
    @endphp

    <div
        class="max-w-4xl space-y-4"
        x-data="{
            lifeOpen: false,
            lifeUrl: '',
            lifeMode: 'archive',
            lifeAssigned: @js(($currentPost ?? $employee->supervisorPosts->first()) !== null),
            lifeName: @js($employee->fullName()),
            historyOpen: false,
            historyLoading: false,
            historyHtml: '',
            historyError: '',
            openLife(mode) {
                this.lifeMode = mode;
                this.lifeUrl = mode === 'archive'
                    ? @js(route('company.employees.archive', $employee))
                    : @js(route('company.employees.restore', $employee));
                this.lifeOpen = true;
            },
            async openHistory() {
                this.historyOpen = true;
                this.historyLoading = true;
                this.historyError = '';
                this.historyHtml = '';
                try {
                    const res = await fetch(@js(route('company.employees.history', $employee)), { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    if (! res.ok) throw new Error('No se pudo cargar el historial.');
                    this.historyHtml = await res.text();
                } catch (e) {
                    this.historyError = e?.message || 'Error al cargar.';
                } finally {
                    this.historyLoading = false;
                }
            },
        }"
    >
        <div class="rounded-lg border border-slate-800 bg-slate-900/80 p-4 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex flex-wrap items-center gap-4">
                    @include('modules.company.employees.partials.avatar', [
                        'employee' => $employee,
                        'canEdit' => $employee->is_active,
                        'autosubmit' => true,
                        'action' => route('company.employees.photo.store', $employee),
                    ])
                    <div>
                        <p class="text-xs text-slate-500">{{ $employee->document_type }} {{ $employee->document_number }}</p>
                        <h2 class="text-xl font-semibold text-white">{{ $employee->fullName() }}</h2>
                        <p class="text-sm text-slate-400">
                            @if ($employee->is_active)
                                Activo
                            @else
                                Archivado{{ $employee->ceased_at ? ' · '.$employee->ceased_at->format('d/m/Y') : '' }}
                            @endif
                            · {{ $employee->jobTitle?->name ?? '—' }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('company.employees.show', $employee) }}" class="inline-flex h-7 items-center rounded-full border border-slate-700 px-3 text-[11px] font-semibold text-slate-200 hover:bg-slate-800">Ficha</a>
                    @if ($employee->is_active)
                        <a href="{{ route('company.employees.edit', $employee) }}" class="inline-flex h-7 items-center rounded-full border border-indigo-800 px-3 text-[11px] font-semibold text-indigo-200 hover:bg-indigo-950">Editar</a>
                        <button type="button" class="inline-flex h-7 items-center rounded-full border border-slate-700 px-3 text-[11px] font-semibold text-slate-200 hover:bg-slate-800" x-on:click="$dispatch('open-employee-reassign')">Reasignar</button>
                    @endif
                    <button type="button" class="inline-flex h-7 items-center rounded-full border border-slate-700 px-3 text-[11px] font-semibold text-slate-200 hover:bg-slate-800" @click="openHistory()">Historial</button>
                    @if ($employee->is_active)
                        <button type="button" class="inline-flex h-7 items-center rounded-full border border-rose-900 px-3 text-[11px] font-semibold text-rose-200 hover:bg-rose-950" @click="openLife('archive')">Archivar</button>
                    @else
                        <button type="button" class="inline-flex h-7 items-center rounded-full border border-emerald-900 px-3 text-[11px] font-semibold text-emerald-200 hover:bg-emerald-950" @click="openLife('restore')">Desarchivar</button>
                    @endif
                </div>
            </div>
            @php
                $currentPost = $currentPost ?? $employee->supervisorPosts->first();
            @endphp
            <p class="text-sm text-slate-400">
                @if ($currentPost)
                    Puesto: {{ $currentPost->name }}
                    @if ($currentPost->installation)
                        · {{ $currentPost->installation->name }}
                    @endif
                    @if ($currentPost->client)
                        · {{ $currentPost->client->name }}
                    @endif
                    @if ($currentPost->modality)
                        · {{ $currentPost->modalityLabel() }}
                    @endif
                @else
                    Sin puesto asignado.
                @endif
            </p>

            <section class="space-y-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Identidad</p>
                <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-x-6 gap-y-3 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">Nacimiento</dt>
                        <dd class="text-white">{{ $day($employee->birth_date) }}{{ $employee->age() !== null ? ' · '.$employee->age().' años' : '' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Lugar de nacimiento</dt>
                        <dd class="text-white">{{ $fact($birthPlace !== '' ? $birthPlace : null) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Expedición</dt>
                        <dd class="text-white">{{ $day($employee->document_issued_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Lugar de expedición</dt>
                        <dd class="text-white">{{ $fact($issuePlace !== '' ? $issuePlace : null) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Sexo</dt>
                        <dd class="text-white">{{ $employee->sex?->label() ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Grupo sanguíneo</dt>
                        <dd class="text-white">{{ $employee->blood_group?->label() ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Nacionalidad</dt>
                        <dd class="text-white">{{ $fact($employee->nationality) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Escolaridad</dt>
                        <dd class="text-white">{{ $fact($employee->education) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Estado civil</dt>
                        <dd class="text-white">{{ $fact($employee->marital_status) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Hijos</dt>
                        <dd class="text-white">{{ $employee->children_count ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Discapacidad</dt>
                        <dd class="text-white">{{ $employee->has_disability ? 'Sí' : 'No' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="space-y-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Contacto y residencia</p>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">Teléfono</dt>
                        <dd class="text-white">{{ $fact($employee->phone) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Correo</dt>
                        <dd class="text-white">{{ $fact($employee->email) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Residencia</dt>
                        <dd class="text-white">{{ $fact($employee->residence_city) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Dirección</dt>
                        <dd class="text-white">{{ $fact($employee->address) }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-slate-500">Emergencia</dt>
                        <dd class="text-white">{{ $fact($employee->emergency_contact) }}{{ $employee->emergency_phone ? ' · '.$employee->emergency_phone : '' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="space-y-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Vinculación laboral</p>
                <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-x-6 gap-y-3 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">Cargo</dt>
                        <dd class="text-white">{{ $employee->jobTitle?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Tipo</dt>
                        <dd class="text-white">{{ $employee->collaboratorType?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Vinculación</dt>
                        <dd class="text-white">{{ $fact($employee->engagement_type) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Cotizante</dt>
                        <dd class="text-white">{{ $fact($employee->contributor_type) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Tipo de contrato</dt>
                        <dd class="text-white">{{ $fact($employee->labor_contract_type) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Ingreso</dt>
                        <dd class="text-white">{{ $day($employee->hired_on) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Vencimiento</dt>
                        <dd class="text-white">{{ $day($employee->labor_contract_ends_on) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Fecha de retiro</dt>
                        <dd class="text-white">{{ $day($employee->left_on ?? $employee->ceased_at) }}</dd>
                    </div>
                </dl>
            </section>

            <section class="space-y-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Seguridad social</p>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">EPS</dt>
                        <dd class="text-white">{{ $codeName($employee->eps_name, $employee->eps_code) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Pensión</dt>
                        <dd class="text-white">{{ $codeName($employee->afp_name, $employee->afp_code) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Caja</dt>
                        <dd class="text-white">{{ $fact($employee->compensation_fund) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">ARL</dt>
                        <dd class="text-white">{{ $codeName($employee->arl_name, $employee->arl_risk_level) }}</dd>
                    </div>
                </dl>
            </section>

            <p class="text-xs text-slate-500">Los certificados PDF, HV y cursos irán en una carpeta documental aparte, no en esta ficha.</p>
        </div>

        @include('modules.company.employees.partials.lifecycle-modal')

        <div x-show="historyOpen" x-cloak class="fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/80 p-4" role="dialog" aria-modal="true">
            <div class="max-h-[85vh] w-full max-w-lg overflow-hidden rounded-xl border border-slate-700 bg-slate-900 shadow-xl" @click.outside="historyOpen = false">
                <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3">
                    <h5 class="text-sm font-semibold text-white">Historial</h5>
                    <button type="button" class="text-xs text-slate-400 hover:text-white" @click="historyOpen = false">Cerrar</button>
                </div>
                <div class="max-h-[70vh] overflow-y-auto p-4">
                    <div x-show="historyLoading" class="py-10 text-center text-sm text-slate-500">Cargando…</div>
                    <div x-show="historyError" class="rounded-lg border border-rose-800/50 bg-rose-950/30 px-3 py-2 text-sm text-rose-200" x-text="historyError"></div>
                    <div x-show="!historyLoading && !historyError" x-html="historyHtml"></div>
                </div>
            </div>
        </div>
    </div>

    @if ($employee->is_active)
        @include('modules.company.employees.partials.reassign-modal', [
            'employee' => $employee,
            'currentPost' => $currentPost ?? null,
            'assignmentTree' => $assignmentTree ?? [],
        ])
    @endif
</x-company-layout>
