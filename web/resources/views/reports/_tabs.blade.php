@php
    $sharedReportFilters = array_filter($filters, fn ($value) => $value !== null);
    if (request()->routeIs('reports.money-flow') && count($query['accounts'] ?? []) === 1) {
        $sharedReportFilters['account'] = $query['accounts'][0];
    }
    $now = now('Europe/Madrid')->format('Y-m');
    $tabMonth = match (true) {
        isset($active) => $active,
        isset($comparisons) => ($selected ?? $comparisons->firstWhere('reference', false))['start']->format('Y-m'),
        isset($year) => $year === (int) substr($now, 0, 4) ? $now : $year.'-01',
        default => $month->format('Y-m'),
    };
    $realMonth = ['month' => min($now, $tabMonth)];
    $compareParams = $periodQuery ?? match (true) {
        isset($year) => ['mode' => 'years', 'periods' => [$year === 1900 ? 1901 : $year - 1, $year], ...$sharedReportFilters],
        $tabMonth > $now => ['mode' => 'months', 'periods' => [$now, $tabMonth], ...$sharedReportFilters],
        default => [...$realMonth, ...$sharedReportFilters],
    };
    $reportTabs = [
        'reports.monthly' => 'Mensual',
        'reports.annual' => 'Anual',
        'reports.compare' => 'Comparar',
        'reports.spending' => 'Análisis del gasto',
        'reports.indicators' => 'Indicadores',
        'reports.money-flow' => 'Saldo y presupuesto',
    ];
@endphp
<nav class="report-tabs" data-report-tabs aria-label="Tipos de informe">
    @foreach($reportTabs as $route => $label)
        @php($params = match ($route) {
            'reports.compare' => $compareParams,
            'reports.spending' => $compareParams + (isset($selectedIndex) ? ['focus' => $selectedIndex] : []),
            'reports.indicators' => request()->routeIs($route) ? $query : $realMonth,
            'reports.money-flow' => request()->routeIs($route) ? $query : $realMonth +
                (isset($sharedReportFilters['account']) ? ['accounts' => [$sharedReportFilters['account']]] : []),
            'reports.monthly' => ['month' => $tabMonth, ...$sharedReportFilters],
            'reports.annual' => ['year' => substr($tabMonth, 0, 4), ...$sharedReportFilters],
        })
        <a class="report-tabs__link {{ request()->routeIs($route) ? 'report-tabs__link--active' : '' }}"
            href="{{ route($route, ['project' => $project, ...$params]) }}"
            @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
