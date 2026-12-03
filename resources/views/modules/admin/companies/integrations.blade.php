<x-admin-layout :title="'Empresa: '.$company->displayName()">
    @include('modules.admin.companies.partials.nav-slots', [
        'company' => $company,
        'companyNavActive' => 'integrations',
    ])
    @include('modules.admin.companies.integrations-body')
</x-admin-layout>
