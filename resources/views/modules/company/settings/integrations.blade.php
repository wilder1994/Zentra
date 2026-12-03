<x-company-layout title="API keys">
    <div class="mb-4 flex items-center justify-between gap-3">
        <a href="{{ route('company.settings.hub', ['group' => 'observatorio']) }}" class="text-sm text-slate-300 hover:text-white">← Ajustes</a>
    </div>
    @include('modules.admin.companies.integrations-body')
</x-company-layout>
