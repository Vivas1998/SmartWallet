@php($period = [$project, 'month' => $month->format('Y-m')])
<nav class="budget-tabs" aria-label="Secciones de presupuesto">
    <a class="budget-tabs__tab" href="{{ route('budgets.index', $period) }}"
       @if(request()->routeIs('budgets.index')) aria-current="page" @endif>Mensual</a>
    <a class="budget-tabs__tab" href="{{ route('budgets.funds.index', $period) }}"
       @if(request()->routeIs('budgets.funds.*')) aria-current="page" @endif>Fondos</a>
    <a class="budget-tabs__tab" href="{{ route('budgets.events.index', $period) }}"
       @if(request()->routeIs('budgets.events.*')) aria-current="page" @endif>Eventos y viajes</a>
    <a class="budget-tabs__tab" href="{{ route('budgets.closure', $period) }}"
       @if(request()->routeIs('budgets.closure')) aria-current="page" @endif>Cierre mensual</a>
</nav>
