@php
    $privateDetails = auth()->user()->can('viewPrivateDetails', $activeProject);
    $groups = [
        'daily' => ['Día a día', [
            ['Resumen', 'summary', 'projects.show'],
            ['Movimientos', 'movements', 'movements.index'],
            ['Calendario', 'calendar', 'calendar.index'],
            ['Presupuesto', 'wallet', 'budgets.index'],
            ['Informes', 'reports', 'reports.monthly'],
        ]],
        'finance' => ['Finanzas', [
            ['Cuentas', 'bank', 'financial-accounts.index'],
            ['Créditos', 'card', 'loans.index'],
            ['Adelantos', 'advances', 'advances.index'],
            ['Patrimonio', 'wealth', 'net-worth.show'],
            ['Objetivos', 'target', 'savings-goals.index'],
            ['Simulador', 'calculator', 'simulator.index'],
        ]],
        'organization' => ['Organización', [
            ['Recurrentes', 'repeat', 'recurrences.index'],
            ['Categorías', 'shapes', 'categories.index'],
            ['Etiquetas', 'tag', 'tags.index'],
            ['Campos personalizados', 'fields', 'custom-fields.index'],
        ]],
        'project' => ['Proyecto', [
            ['Miembros', 'users', 'project-members.index'],
            ...($privateDetails ? [
                ['Historial', 'history', 'audit-logs.index'],
                ['Papelera', 'trash', 'movements.trash'],
            ] : []),
            ['Configuración', 'settings', 'projects.settings'],
        ]],
    ];

    // Las páginas secundarias destacan su sección. Papelera comparte prefijo con Movimientos.
    $currentSection = match (true) {
        request()->routeIs('movements.trash*') => 'movements.trash',
        request()->routeIs('planned-movements.*', 'project-transfers.*') => 'movements.index',
        request()->routeIs('projects.show') => 'projects.show',
        request()->routeIs('projects.*') => 'projects.settings',
        request()->routeIs('reports.*') => 'reports.monthly',
        request()->routeIs('net-worth.*') => 'net-worth.show',
        default => explode('.', request()->route()->getName())[0].'.index',
    };
@endphp

@foreach ($groups as $key => [$title, $links])
    @if ($key === 'daily')
        <p class="sidebar__heading">{{ $title }}</p>
        @include('projects._navigation-links')
    @else
        <details class="sidebar__group" data-nav-group="{{ $key }}"
                 @if ($key === 'finance' || in_array($currentSection, array_column($links, 2), true)) open @endif>
            <summary class="sidebar__heading">{{ $title }} <x-nav-icon name="down"/></summary>
            @include('projects._navigation-links')
        </details>
    @endif
@endforeach
