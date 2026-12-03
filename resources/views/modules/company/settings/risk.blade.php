<x-company-layout title="Motor de riesgos">
    <div class="mb-4">
        <a href="{{ route('company.settings.hub', ['group' => 'observatorio']) }}" class="text-sm text-slate-300 hover:text-white">← Ajustes</a>
    </div>
    @include('modules.company.settings.panels.observatory-risk')
</x-company-layout>
