@extends('layouts.app')

@section('title', 'Informe anual '.$year.' de '.$project->name)

@section('content')
    @php
        $money = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';
        $sharedFilters = array_filter($filters, fn ($value) => $value !== null);
        $detailBase = ['from' => $year.'-01-01', 'to' => $year.'-12-31', ...$sharedFilters];
        $annualPoints = $report['months']->map(function ($item) use ($historyStart, $sharedFilters, $project) {
            $date = \Carbon\CarbonImmutable::parse($item['key'].'-01', 'Europe/Madrid');
            $known = $historyStart && $historyStart <= $date->endOfMonth()->toDateString();
            $real = $known && ! $item['planned'];

            return [
                'key' => $item['key'], 'short' => mb_substr($item['label'], 0, 3),
                'label' => ucfirst($date->locale('es')->translatedFormat('F Y')),
                'values' => $real ? [$item['income_cents'], $item['expense_cents']] : [null, null],
                'note' => match (true) {
                    $item['planned'] => 'Planificación',
                    ! $known => 'Sin histórico',
                    $historyStart > $date->toDateString() => 'Histórico parcial',
                    $date->isSameMonth(now('Europe/Madrid')) => 'Mes en curso',
                    default => null,
                },
                'url' => route('reports.monthly', [$project, 'month' => $item['key'], ...$sharedFilters]),
            ];
        });
    @endphp
    <header class="page-heading"><div class="page-heading__copy"><a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a><p class="eyebrow">Análisis financiero</p><h1 class="page-heading__title">Informes</h1><p class="page-heading__intro">Revisa el año natural sin borrar ni reiniciar el historial al cambiar de ejercicio.</p></div></header>
    @include('reports._tabs')

    <nav class="month-switcher report-period-switcher" aria-label="Cambiar año del informe">
        @if($year > 1900)
            <a class="button button--secondary button--small" href="{{ route('reports.annual', ['project' => $project, 'year' => $year - 1, ...$sharedFilters]) }}">← {{ $year - 1 }}</a>
        @else
            <span></span>
        @endif
        <div class="month-switcher__current"><span class="eyebrow">Año natural</span><strong>{{ $year }}</strong></div>
        @if($year < 2199)
            <a class="button button--secondary button--small" href="{{ route('reports.annual', ['project' => $project, 'year' => $year + 1, ...$sharedFilters]) }}">{{ $year + 1 }} →</a>
        @else
            <span></span>
        @endif
    </nav>
    @include('reports._period-filters', ['context' => ['year' => $year]])

    @if($report['months']->contains('planned', true))
        <div class="alert alert--info" role="note">
            <p class="alert__title">Resultados reales y planificación están separados.</p>
            <p>La gráfica llega hasta el mes actual. En la tabla puedes consultar el presupuesto y los importes registrados para los meses futuros.</p>
        </div>
    @endif
    @include('reports._summary', ['budgetCaption' => $report['actual_budget_cents'] === $report['budget_cents'] ? 'presupuesto anual' : 'plan anual; '.$money($report['actual_budget_cents']).' transcurrido', 'remainingCaption' => 'sobre los meses transcurridos'])

    <section class="content-section" aria-labelledby="annual-evolution-title">
        <div class="section-heading"><div><p class="eyebrow">Evolución</p><h2 class="section-heading__title" id="annual-evolution-title">Ingresos y gasto por mes</h2></div></div>
        @include('reports._trend', [
            'chartId' => 'annual-chart', 'title' => 'Evolución mensual de '.$year, 'points' => $annualPoints,
            'series' => ['Ingresos', 'Gasto neto'], 'format' => $money,
            'selectedMonth' => now('Europe/Madrid')->format('Y-m'),
        ])
        <div class="movement-table-wrap report-table-wrap" id="annual-chart-table" tabindex="0" role="region" aria-label="Tabla de resultados mensuales de {{ $year }}">
            <table class="movement-table report-table">
                <thead>
                    <tr>
                        <th scope="col">Mes</th>
                        <th scope="col" class="movement-table__amount">Presupuesto</th>
                        <th scope="col" class="movement-table__amount">Gasto neto</th>
                        <th scope="col" class="movement-table__amount">Consumo</th>
                        <th scope="col" class="movement-table__amount">Ingresos</th>
                        <th scope="col" class="movement-table__amount">Balance</th>
                        <th scope="col">Estado</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($report['months'] as $position => $item)
                        @php($point = $annualPoints[$position])
                        @php($showAmounts = $item['planned'] || $point['values'][0] !== null)
                        <tr>
                            <td data-label="Mes"><a class="text-link" href="{{ route('movements.index', ['project' => $project, 'month' => $item['key'], ...$sharedFilters]) }}">{{ $item['label'] }}</a></td>
                            <td class="movement-table__amount" data-label="Presupuesto">{{ $money($item['budget_cents']) }}</td>
                            <td class="movement-table__amount" data-label="Gasto neto">{{ $showAmounts ? $money($item['expense_cents']) : '—' }}</td>
                            <td class="movement-table__amount" data-label="Consumo">{{ $showAmounts ? $money($item['consumed_cents']) : '—' }}</td>
                            <td class="movement-table__amount" data-label="Ingresos">{{ $showAmounts ? $money($item['income_cents']) : '—' }}</td>
                            <td class="movement-table__amount" data-label="Balance">{{ $showAmounts ? $money($item['balance_cents']) : '—' }}</td>
                            <td data-label="Estado"><span class="badge {{ $item['planned'] ? 'badge--muted' : ($item['remaining_cents'] < 0 ? 'badge--warning' : '') }}">{{ $point['values'][0] === null ? $point['note'] : ($item['remaining_cents'] < 0 ? 'Excedido' : ($point['note'] ?? 'Real')) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @if($report['months']->contains(fn ($item) => $item['investment_contribution_cents'] !== 0 || $item['investment_withdrawal_cents'] !== 0 || $item['savings_contribution_cents'] !== 0 || $item['savings_withdrawal_cents'] !== 0))
        <section class="content-section" aria-labelledby="annual-special-evolution-title">
            <div class="section-heading"><div><p class="eyebrow">Flujos independientes</p><h2 class="section-heading__title" id="annual-special-evolution-title">Evolución de ahorro e inversión</h2></div></div>
            <div class="movement-table-wrap report-table-wrap"><table class="movement-table report-table"><thead><tr><th>Mes</th><th class="movement-table__amount">Ahorro aportado</th><th class="movement-table__amount">Ahorro retirado</th><th class="movement-table__amount">Inversión aportada</th><th class="movement-table__amount">Inversión retirada</th></tr></thead><tbody>@foreach($report['months'] as $item)<tr><td data-label="Mes"><a class="text-link" href="{{ route('movements.index', ['project' => $project, 'month' => $item['key'], ...$sharedFilters]) }}">{{ $item['label'] }}</a></td><td class="movement-table__amount" data-label="Ahorro aportado">{{ $money($item['savings_contribution_cents']) }}</td><td class="movement-table__amount" data-label="Ahorro retirado">{{ $money($item['savings_withdrawal_cents']) }}</td><td class="movement-table__amount" data-label="Inversión aportada">{{ $money($item['investment_contribution_cents']) }}</td><td class="movement-table__amount" data-label="Inversión retirada">{{ $money($item['investment_withdrawal_cents']) }}</td></tr>@endforeach</tbody></table></div>
        </section>
    @endif

    @include('reports._advances')
    @include('reports._categories', ['detailBase' => $detailBase])
    @include('reports._special_operations')
@endsection
