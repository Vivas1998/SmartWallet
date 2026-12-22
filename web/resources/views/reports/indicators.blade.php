@extends('layouts.app')

@section('title', 'Indicadores de '.$project->name)

@section('content')
    @php
        $link = fn ($changes = []) => route('reports.indicators', ['project' => $project, ...$query, ...$changes]);
        $targetText = fn ($metric, $target) => ($target['direction'] === 'min' ? 'Mín. ' : 'Máx. ').$metric->format($target['value']);
        $money = fn ($value) => $value === null ? '—' : number_format($value / 100, 2, ',', '.').' €';
        $monthText = fn ($key) => substr($key, 5).'/'.substr($key, 0, 4);
        $report = $current['report'];
        $coverage = $current['coverage'];
        $selectedTarget = $settings['targets'][$indicator->value] ?? null;
        $short = ! in_array($range, ['custom', 'year'], true);
        $maximum = $today->format('Y-m');
        $trend = $timeline->map(fn ($row) => [
            'key' => $row['key'], 'short' => mb_substr($row['label'], 0, 3), 'label' => $row['label'],
            'values' => [$row['values'][$indicator->value]], 'url' => $link(['at' => $row['key']]).'#indicadores',
            'note' => match (true) {
                ! $row['known'] => 'Sin histórico',
                $row['values'][$indicator->value] === null => $indicator->unavailableReason($row['coverage']),
                $indicator->value === 'months_covered' && $row['coverage']['missing_months'] => 'Estimación con '.(6 - count($row['coverage']['missing_months'])).' de 6 meses',
                $row['partial'] => 'Histórico parcial',
                ! $row['report']['end']->isLastOfMonth() => 'Hasta el día '.$row['report']['end']->day,
                default => null,
            },
        ]);
    @endphp
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Análisis financiero</p>
            <h1 class="page-heading__title">Informes</h1>
            <p class="page-heading__intro">Consulta los indicadores de todo el proyecto con tus objetivos personales.</p>
        </div>
    </header>
    @include('reports._tabs')
    <form class="filter-panel comparison-form" method="get" action="{{ route('reports.indicators', $project) }}" data-comparison-form>
        <input type="hidden" name="indicator" value="{{ $indicator->value }}">
        <div class="comparison-form__periods">
            <label class="field"><span class="field__label">Evolución</span>
                <select class="field__control" name="range" data-comparison-mode>
                    @foreach($ranges as $value => $label)
                        <option value="{{ $value }}" @selected((string) $value === $range)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field" data-comparison-for="3 6 12" @if(! $short) hidden @endif>
                <span class="field__label">Hasta el mes</span>
                <input class="field__control" type="month" name="month" value="{{ $until->format('Y-m') }}" min="1900-01" max="{{ $maximum }}" required @disabled(! $short)>
            </label>
            <label class="field" data-comparison-for="year" @if($range !== 'year') hidden @endif>
                <span class="field__label">Año natural</span>
                <input class="field__control" type="number" name="year" min="1900" max="{{ $today->year }}" value="{{ $until->year }}" required @disabled($range !== 'year')>
            </label>
            @foreach(['from_month' => ['Desde', $from], 'to_month' => ['Hasta', $until]] as $name => [$label, $date])
                <label class="field" data-comparison-for="custom" @if($range !== 'custom') hidden @endif>
                    <span class="field__label">{{ $label }}</span>
                    <input class="field__control" type="month" name="{{ $name }}" value="{{ $date->format('Y-m') }}" min="1900-01" max="{{ $maximum }}" required @disabled($range !== 'custom')>
                </label>
            @endforeach
            <button type="submit" class="button button--primary">Ver indicadores</button>
        </div>
    </form>

    @include('reports._indicator-settings')
    <section class="indicators" id="indicadores" aria-labelledby="indicators-title">
        <div class="section-heading">
            <div>
                <p class="eyebrow">Indicadores del mes</p>
                <h2 class="section-heading__title" id="indicators-title">{{ $current['label'] }}</h2>
            </div>
            <span class="indicators__muted">Del 1 al {{ $report['end']->day }} · {{ $report['end']->isLastOfMonth() ? 'Mes completo' : 'Mes en curso' }}</span>
        </div>
        @if(! $current['known'] || $current['partial'])
            <p class="comparison-note comparison-note--warning">
                {{ $current['known'] ? 'Este mes tiene histórico parcial.' : 'No hay histórico para este mes.' }}
                @if($historyStart) El primer dato del proyecto es del {{ \Carbon\CarbonImmutable::parse($historyStart)->format('d/m/Y') }}. @endif
            </p>
        @endif
        <p class="indicators__muted">Selecciona un indicador para consultar su cálculo y su evolución. Los objetivos se aplican también a los meses anteriores.</p>
        <nav class="indicators__cards" aria-label="Elegir indicador">
            @foreach($indicators as $metric)
                @php($target = $settings['targets'][$metric->value] ?? null)
                @php($value = $current['values'][$metric->value])
                <a class="indicator-card" href="{{ $link(['indicator' => $metric->value]) }}#calculo" @if($indicator === $metric) aria-current="true" @endif>
                    <span class="indicator-card__name">{{ $metric->label() }}</span>
                    <strong class="indicator-card__value">{{ $metric->format($value) }}</strong>
                    @if($value === null)
                        <small>{{ $current['known'] ? $metric->unavailableReason($coverage) : 'Sin histórico' }}</small>
                    @elseif($metric->value === 'months_covered' && $coverage['missing_months'])
                        <small>Estimación con {{ 6 - count($coverage['missing_months']) }} de 6 meses</small>
                    @endif
                    @if($target)
                        <small>{{ $targetText($metric, $target) }}</small>
                        @include('reports._indicator-status', ['met' => $current['targets'][$metric->value]])
                    @endif
                </a>
            @endforeach
        </nav>

        @include('reports._indicator-calculation')
        <section class="indicators__timeline" aria-labelledby="timeline-caption timeline-title" id="evolucion">
            <div class="section-heading">
                <div>
                    <p class="eyebrow" id="timeline-caption">Evolución mensual</p>
                    <h2 class="section-heading__title" id="timeline-title">{{ $indicator->label() }}</h2>
                </div>
                @if($selectedTarget)<strong>{{ $targetText($indicator, $selectedTarget) }}</strong>@endif
            </div>
            @include('reports._trend', [
                'chartId' => 'indicator-chart', 'title' => 'De '.$timeline->first()['label'].' a '.$timeline->last()['label'],
                'points' => $trend, 'series' => [$indicator->label()], 'selectedMonth' => $active,
                'format' => $indicator->format(...), 'goal' => $selectedTarget['value'] ?? null,
                'goalLabel' => $selectedTarget ? $targetText($indicator, $selectedTarget) : null,
            ])
            <p class="indicators__muted">Pulsa un mes para ver sus diez indicadores. El mes en curso incluye los datos hasta hoy.</p>
            <div id="indicator-chart-table" class="movement-table-wrap report-table-wrap" role="region" aria-label="Tabla mensual de {{ $indicator->label() }}" tabindex="0">
                <table class="movement-table report-table">
                    <thead><tr><th scope="col">Mes</th><th scope="col" class="movement-table__amount">Resultado</th>@if($selectedTarget)<th scope="col">Objetivo</th>@endif</tr></thead>
                    <tbody>
                        @foreach($timeline->reverse() as $key => $row)
                            <tr>
                                <td data-label="Mes">
                                    <a class="text-link" href="{{ $link(['at' => $key]) }}#indicadores" @if($active === $key) aria-current="true" @endif>{{ $row['label'] }}</a>
                                    @if($active === $key)<small> · Seleccionado</small>@endif
                                    @if(! $row['known'])<small> · Sin histórico</small>
                                    @elseif($row['partial'])<small> · Histórico parcial</small>
                                    @elseif(! $row['report']['end']->isLastOfMonth())<small> · Hasta el día {{ $row['report']['end']->day }}</small>@endif
                                </td>
                                <td class="movement-table__amount" data-label="Resultado">
                                    {{ $indicator->format($row['values'][$indicator->value]) }}
                                    @if($row['known'] && $row['values'][$indicator->value] === null)
                                        <small class="indicators__reason">{{ $indicator->unavailableReason($row['coverage']) }}</small>
                                    @elseif($indicator->value === 'months_covered' && $row['known'] && $row['coverage']['missing_months'])
                                        <small class="indicators__reason">Estimación · {{ 6 - count($row['coverage']['missing_months']) }} de 6 meses</small>
                                    @endif
                                </td>
                                @if($selectedTarget)<td data-label="Objetivo">@include('reports._indicator-status', ['met' => $row['targets'][$indicator->value]])</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($earlier || $later)
                <nav class="breakdown__pages" aria-label="Tramos del intervalo elegido">
                    @if($earlier)<a class="text-link" href="{{ $link(['at' => $earlier]) }}#evolucion">← Meses anteriores</a>@endif
                    <span>{{ $first->format('m/Y') }} – {{ $last->format('m/Y') }}</span>
                    @if($later)<a class="text-link" href="{{ $link(['at' => $later]) }}#evolucion">Meses posteriores →</a>@endif
                </nav>
            @endif
        </section>
    </section>
@endsection
