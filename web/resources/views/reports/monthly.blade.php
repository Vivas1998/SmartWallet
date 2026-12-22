@extends('layouts.app')

@section('title', 'Informe mensual de '.$project->name)

@section('content')
    @php
        $money = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';
        $sharedFilters = array_filter($filters, fn ($value) => $value !== null);
        $detailBase = ['month' => $month->format('Y-m'), ...$sharedFilters];
    @endphp
    <header class="page-heading"><div class="page-heading__copy"><a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a><p class="eyebrow">Análisis financiero</p><h1 class="page-heading__title">Informes</h1><p class="page-heading__intro">Comprende dónde se va el dinero y abre el detalle que forma cada cifra.</p></div></header>
    @include('reports._tabs')

    <nav class="month-switcher report-period-switcher" aria-label="Cambiar mes del informe">
        @if($report['key'] > '1900-01')
            <a class="button button--secondary button--small" href="{{ route('reports.monthly', ['project' => $project, 'month' => $month->subMonth()->format('Y-m'), ...$sharedFilters]) }}">← Anterior</a>
        @else
            <span></span>
        @endif
        <div class="month-switcher__current"><span class="eyebrow">Informe mensual</span><strong>{{ $report['label'] }}</strong></div>
        @if($report['key'] < '2199-12')
            <a class="button button--secondary button--small" href="{{ route('reports.monthly', ['project' => $project, 'month' => $month->addMonth()->format('Y-m'), ...$sharedFilters]) }}">Siguiente →</a>
        @else
            <span></span>
        @endif
    </nav>

    @include('reports._period-filters', ['context' => ['month' => $report['key']]])

    @include('reports._summary', ['budgetCaption' => 'presupuesto completo del mes', 'remainingCaption' => 'saldo global del mes'])

    @php($comparisonQuery = $report['start']->isSameMonth(now('Europe/Madrid'))
        ? ['mode' => 'partial', 'month' => $report['key']]
        : ['mode' => 'months', 'periods' => [$report['key'], $cards[0]['key'], $cards[1]['key']]])
    <section class="content-section" aria-labelledby="automatic-comparison-title">
        <div class="section-heading"><div><p class="eyebrow">Cambio automático</p><h2 class="section-heading__title" id="automatic-comparison-title">Comparación del gasto neto</h2></div><a class="text-link" href="{{ route('reports.compare', ['project' => $project, ...$comparisonQuery, ...$sharedFilters]) }}">Abrir comparador</a></div>
        <div class="period-comparisons">
            @foreach($cards as $card)
                <a class="period-comparison" href="{{ route('movements.index', ['project' => $project, 'from' => $card['start']->toDateString(), 'to' => $card['end']->toDateString(), ...$sharedFilters]) }}">
                    <small>Frente a {{ $card['label'] }}{{ $comparisonQuery['mode'] === 'partial' ? ' · del 1 al '.$card['end']->day : '' }}</small>
                    <strong>@include('reports._variation', ['change' => $card['change']])</strong>
                    @if($card['known']) <span>Gasto anterior · {{ $money($card['expense_cents']) }}</span> @endif
                </a>
            @endforeach
        </div>
    </section>

    @include('reports._advances')
    @include('reports._categories', ['detailBase' => $detailBase])
    @include('reports._special_operations')
@endsection
