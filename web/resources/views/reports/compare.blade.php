@extends('layouts.app')

@section('title', 'Comparar periodos de '.$project->name)

@section('content')
    @php
        $money = fn (?int $cents) => $cents === null ? '—' : number_format($cents / 100, 2, ',', '.').' €';
        $sharedFilters = array_filter($filters, fn ($value) => $value !== null);
        $barScale = new \App\Support\ReportScale($comparisons->where('known', true)->flatMap(
            fn ($item) => $item['planned'] ? [$item['budget_cents']] : [$item['budget_cents'], $item['expense_cents'], $item['income_cents']]
        ));
        $dates = fn ($item) => $item['start']->format('d/m/Y').' – '.$item['end']->format('d/m/Y');
        $movements = fn ($item, $category = null) => route('movements.index', [
            'project' => $project, 'from' => $item['start']->toDateString(), 'to' => $item['end']->toDateString(),
            ...$sharedFilters, ...($category === null ? [] : ['category' => $category]),
        ]);
        $effectiveDay = $intervals && $mode !== 'custom' ? $intervals[0]->end->day : null;
        $included = $samples->where('known', true)->count();
        $detail = fn ($key, $item, $scope = []) => route('reports.detail', [
            'project' => $project, ...$detailQuery, 'source' => 'compare', 'metric' => $key, 'item' => $item, ...$scope,
        ]);
    @endphp
    <header class="page-heading">
        <div class="page-heading__copy">
            <a class="back-link" href="{{ route('projects.show', $project) }}">← {{ $project->name }}</a>
            <p class="eyebrow">Análisis financiero</p>
            <h1 class="page-heading__title">Informes</h1>
            <p class="page-heading__intro">Compara el gasto, los ingresos y el presupuesto de este proyecto entre periodos.</p>
        </div>
    </header>
    @include('reports._tabs')
    @include('reports._comparison-form')

    @if($effectiveDay)
        <p class="comparison-note">
            Del 1 al {{ $effectiveDay }} de cada mes.
            @if($effectiveDay < $day)
                El corte se ha ajustado para comparar el mismo número de días sin incluir fechas futuras.
            @endif
            Se mantiene el presupuesto completo de cada mes.
        </p>
    @elseif($mode === 'custom')
        <p class="comparison-note">
            @php($lengths = $comparisons->map(fn ($item) => (int) $item['start']->diffInDays($item['end']->startOfDay()) + 1))
            @if($lengths[0] !== $lengths[1])
                Los intervalos tienen distinta duración ({{ $lengths[0] }} y {{ $lengths[1] }} días). Se comparan totales.
            @endif
            El presupuesto suma los límites completos de los meses incluidos, sin prorratearlos.
        </p>
    @endif
    @if($comparisons->contains('incomplete', true) || $comparisons->contains('known', false))
        <p class="comparison-note comparison-note--warning">
            @if($historyStart) Hay histórico desde el {{ $historyStart->format('d/m/Y') }}. @endif
            @if($averageCount && $included < $averageCount)
                @if($included) Media calculada con {{ $included }} de {{ $averageCount }} meses. @else No hay meses disponibles para calcular la media. @endif
            @endif
            Los periodos sin histórico se excluyen del cálculo. Los meses registrados sin gasto cuentan como cero.
        </p>
    @endif

    <div class="comparison-chart" role="group" aria-label="Comparación visual de presupuesto, gasto e ingresos">
        @foreach($comparisons as $position => $item)
            @php($average = $averageCount && $item['reference'])
            <article class="comparison-card">
                <div class="comparison-card__heading">
                    <div>
                        <h2>{{ $item['label'] }}</h2>
                        <span class="comparison-card__dates">
                            @if($average) {{ $included }} de {{ $averageCount }} meses con histórico
                            @else {{ $dates($item) }} @endif
                        </span>
                    </div>
                    @if($item['planned']) <span class="badge badge--muted">Planificación</span>
                    @elseif(! $item['known']) <span class="badge badge--muted">Sin histórico</span>
                    @elseif($item['incomplete']) <span class="badge badge--muted">Histórico parcial</span>
                    @elseif($item['reference']) <span class="badge badge--muted">Referencia</span> @endif
                </div>
                @if($item['known'])
                    <div class="comparison-card__bars">
                        @foreach(['budget' => 'Presupuesto', 'expense' => 'Gasto neto', 'income' => 'Ingresos'] as $metric => $label)
                            @continue($item['planned'] && $metric !== 'budget')
                            @php($value = $item[$metric.'_cents'])
                            <div>
                                <span>{{ $label }}</span>
                                @include('reports._bar', ['scale' => $barScale, 'tone' => $metric, 'value' => $value])
                                <strong><a class="report-figure" href="{{ $detail($metric.'_cents', $position) }}">{{ $money($value) }}</a></strong>
                            </div>
                        @endforeach
                    </div>
                    @unless($item['reference'] || $item['planned'] || $reference['planned'])
                        <p class="comparison-card__variation"><small>Variación del gasto frente a {{ $reference['label'] }}</small><strong>@include('reports._variation', ['change' => $item['change'], 'detailUrl' => $detail('expense_cents', $position)])</strong></p>
                    @endunless
                @endif
                @if($average)
                    <details class="comparison-card__samples" id="comparison-samples">
                        <summary class="text-link">Ver meses de la media</summary>
                        <ul>
                            @foreach($samples as $sampleIndex => $sample)
                                <li>
                                    @if($sample['known'])
                                        <a class="text-link" href="{{ $movements($sample) }}">{{ $dates($sample) }}</a>
                                        <strong><a class="report-figure" href="{{ $detail('expense_cents', $position, ['sample' => $sampleIndex]) }}">{{ $money($sample['expense_cents']) }}</a></strong>
                                    @else
                                        <span>{{ $dates($sample) }}</span><span>Sin histórico</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @elseif($item['known'])
                    @if(array_sum($item['advances']))
                        @if(in_array($mode, ['months', 'years'], true))
                            <a class="text-link" href="{{ route($mode === 'months' ? 'reports.monthly' : 'reports.annual', [$project, ...($mode === 'months' ? ['month' => $item['key']] : ['year' => $item['key']]), ...$sharedFilters]) }}#advance-report-title">Por recuperar al cierre · {{ $money($item['advances']['closing']) }}</a>
                        @else
                            <small>Por recuperar al cierre · {{ $money($item['advances']['closing']) }}</small>
                        @endif
                    @endif
                    <a class="text-link" href="{{ $movements($item) }}">Ver movimientos del periodo</a>
                @endif
            </article>
        @endforeach
    </div>

    <div class="movement-table-wrap report-table-wrap" role="region" aria-label="Comparación por periodo" tabindex="0">
        <table class="movement-table report-table">
            <thead>
                <tr>
                    <th scope="col">Periodo</th>
                    @foreach($columns as $key => $label)
                        <th scope="col" class="movement-table__amount">{{ $label }}</th>
                        @if($key === 'expense_cents')<th scope="col" class="movement-table__amount">Variación</th>@endif
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($comparisons as $position => $item)
                    <tr>
                        <td data-label="Periodo">
                            <strong>{{ $item['label'] }}</strong>
                            @if($item['planned']) <small>Planificación</small> @endif
                        </td>
                        @foreach($columns as $key => $label)
                            <td class="movement-table__amount" data-label="{{ $label }}">@if($item['known'])<a class="report-figure" href="{{ $detail($key, $position) }}">{{ $money($item[$key]) }}</a>@else — @endif</td>
                            @if($key === 'expense_cents')
                                <td class="movement-table__amount" data-label="Variación">
                                    @if($item['reference']) Referencia
                                    @elseif($item['planned'] || $reference['planned']) —
                                    @else @include('reports._variation', ['change' => $item['change'], 'detailUrl' => $detail($key, $position)])
                                    @endif
                                </td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <section class="content-section" aria-labelledby="comparison-categories-title">
        <div class="section-heading"><div><p class="eyebrow">Misma clasificación</p><h2 class="section-heading__title" id="comparison-categories-title">Categorías por periodo</h2></div></div>
        @if($comparisonCategories->isEmpty())
            <div class="compact-empty"><p>No hay gasto categorizado en los periodos seleccionados.</p></div>
        @else
            <div class="movement-table-wrap report-table-wrap" role="region" aria-label="Tabla de gasto de cada categoría por periodo" tabindex="0">
                <table class="movement-table report-table">
                    <thead>
                        <tr>
                            <th scope="col">Categoría</th>
                            @foreach($comparisons as $item)<th scope="col" class="movement-table__amount">{{ $item['label'] }}</th>@endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($comparisonCategories as $category)
                            <tr>
                                <td data-label="Categoría"><strong>{{ $category['name'] }}</strong></td>
                                @foreach($comparisons as $index => $item)
                                    <td class="movement-table__amount" data-label="{{ $item['label'] }}">
                                        @if($item['known'])
                                            <a class="report-figure" href="{{ $detail('expense_cents', $index, ['group' => (int) $category['category_id']]) }}">{{ $money($category['values'][$index]) }}</a>
                                        @else
                                            {{ $money($category['values'][$index]) }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
